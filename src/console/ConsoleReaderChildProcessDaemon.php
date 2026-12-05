<?php

/*
 *
 *      _    _ _
 *     / \  | | |_ __ _ _   _
 *    / _ \ | | __/ _` | | | |
 *   / ___ \| | || (_| | |_| |
 *  /_/   \_\_|\__\__,_|\__, |
 *                       |___/
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Original work by the PocketMine Team.
 * https://www.pocketmine.net/
 *
 * @author Altay Team
 * @link https://github.com/altayofficial
 */

declare(strict_types=1);

namespace pocketmine\console;

use pocketmine\utils\AssumptionFailedError;
use pocketmine\utils\MainLogger;
use pocketmine\utils\Terminal;
use pocketmine\utils\Utils;
use Symfony\Component\Filesystem\Path;
use function base64_decode;
use function base64_encode;
use function count;
use function ctype_digit;
use function escapeshellarg;
use function explode;
use function fgets;
use function fopen;
use function function_exists;
use function fwrite;
use function json_encode;
use function mt_rand;
use function preg_replace;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function rtrim;
use function shell_exec;
use function sprintf;
use function stream_isatty;
use function stream_select;
use function substr;
use function trim;
use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;
use const STDIN;
use const STDOUT;

/**
 * This pile of shit exists because PHP on Windows is broken, and can't handle stream_select() on stdin or pipes
 * properly - stdin native triggers stream_select() when a key is pressed, causing it to get stuck in fgets()
 * waiting for a line that might never come (and Windows doesn't support character-based reading either), and
 * pipes just constantly trigger stream_select() instead of only when data is returned, rendering it useless.
 *
 * This results in whichever process reads stdin getting stuck on shutdown, which previously forced us to kill
 * the entire server process to make it go away.
 *
 * To get around this problem, we delegate the responsibility of reading stdin to a subprocess, which we can
 * then brutally murder when the server shuts down, without killing the entire server process.
 * Thankfully, stream_select() actually works properly on sockets, so we can use them for inter-process
 * communication.
 */
final class ConsoleReaderChildProcessDaemon{
	public const TOKEN_DELIMITER = ":";
	public const TOKEN_HASH_ALGO = "xxh3";

	private \PrefixedLogger $logger;
	/** @var resource */
	private $subprocess;
	/** @var resource */
	private $socket;
	private int $commandTokenSeed;

	private ?ConsolePrompt $prompt = null;
	private ?MainLogger $mainLogger = null;
	private ?string $savedTerminalMode = null;

	/**
	 * Passing a completer turns on the line editor (history, tab completion, hints) when the console supports it.
	 * Otherwise, or on unsupported consoles, lines are read the plain old way.
	 */
	public function __construct(
		\Logger $logger,
		private ?ConsoleCompleter $completer = null,
		private ?string $historyFile = null
	){
		$this->logger = new \PrefixedLogger($logger, "Console Reader Daemon");
		$this->commandTokenSeed = mt_rand();

		if($this->completer !== null && $logger instanceof MainLogger && self::isLineEditorSupported()){
			$mode = trim((string) shell_exec("stty -g 2>/dev/null"));
			if($mode !== ""){
				$this->savedTerminalMode = $mode;
				$this->mainLogger = $logger;
				$this->prompt = new ConsolePrompt();
				$logger->setConsolePrompt($this->prompt);
			}else{
				$this->logger->debug("stty isn't usable, falling back to plain console input");
			}
		}

		$this->prepareSubprocess();
	}

	private static function isLineEditorSupported() : bool{
		return
			Utils::getOS() !== Utils::OS_WINDOWS &&
			function_exists('pcntl_signal') &&
			function_exists('shell_exec') &&
			stream_isatty(STDIN) &&
			stream_isatty(STDOUT);
	}

	private function prepareSubprocess() : void{
		//Windows sucks, and likes to corrupt UTF-8 file paths when they travel to the subprocess, so we base64 encode
		//the path to avoid the problem. This is an abysmally shitty hack, but here we are :(
		$command = [
			PHP_BINARY,
			'-dopcache.enable_cli=0',
			'-r',
			sprintf('require base64_decode("%s", true);', base64_encode(Path::join(__DIR__, 'ConsoleReaderChildProcess.php'))),
			(string) $this->commandTokenSeed
		];
		if($this->prompt !== null){
			$command[] = "tty";
			$command[] = base64_encode($this->historyFile ?? "");
			$command[] = Terminal::hasFormattingCodes() ? "1" : "0";
		}
		$sub = Utils::assumeNotFalse(proc_open(
			$command,
			[
				1 => ['socket'],
				2 => Utils::assumeNotFalse(fopen("php://stderr", "w")),
			],
			$pipes
		), "Something has gone horribly wrong");

		$this->subprocess = $sub;
		$this->socket = $pipes[1];
	}

	private function shutdownSubprocess() : void{
		//we have no way to signal to the subprocess to shut down gracefully; besides, Windows sucks, and the subprocess
		//gets stuck in a blocking fgets() read because stream_select() is a hunk of junk (hence the separate process in
		//the first place).
		proc_terminate($this->subprocess);
		proc_close($this->subprocess);
	}

	/**
	 * Returns the next command the user entered, or null if there isn't one yet. Line editor traffic (prompt updates,
	 * completion requests) is dealt with along the way.
	 */
	public function readLine() : ?string{
		while(true){
			$r = [$this->socket];
			$w = null;
			$e = null;
			if(stream_select($r, $w, $e, 0, 0) !== 1){
				return null;
			}
			$line = fgets($this->socket);
			if($line === false){
				$this->logger->debug("Lost connection to subprocess, restarting (maybe the child process was killed from outside?)");
				$this->shutdownSubprocess();
				$this->prepareSubprocess();
				return null;
			}
			$line = rtrim($line, "\n");

			if($line === ""){
				//keepalive
				continue;
			}

			$message = ConsoleReaderChildProcessUtils::parseMessage($line, $this->commandTokenSeed);
			if($message === null || $message === ""){
				//this is not a command - it may be some kind of error output from the subprocess
				//write it directly to the console
				$this->logger->warning("Unexpected output from child process: $line");
				continue;
			}

			$payload = substr($message, 1);
			switch($message[0]){
				case ConsoleReaderChildProcessUtils::MESSAGE_COMMAND:
					$command = preg_replace("#\\x1b\\x5b([^\\x1b]*\\x7e|[\\x40-\\x50])#", "", trim($payload)) ?? throw new AssumptionFailedError("This regex is assumed to be valid");
					$command = preg_replace('/[[:cntrl:]]/', '', $command) ?? throw new AssumptionFailedError("This regex is assumed to be valid");
					if($command !== ""){
						return $command;
					}
					break;
				case ConsoleReaderChildProcessUtils::MESSAGE_PROMPT:
					$prompt = base64_decode($payload, true);
					if($prompt !== false && $this->prompt !== null){
						$this->prompt->setLine($prompt);
					}
					break;
				case ConsoleReaderChildProcessUtils::MESSAGE_COMPLETE:
					$this->handleCompletionRequest($payload);
					break;
				default:
					$this->logger->warning("Unexpected message type from child process: $line");
			}
		}
	}

	private function handleCompletionRequest(string $payload) : void{
		if($this->completer === null){
			return;
		}
		$parts = explode(" ", $payload, 2);
		if(count($parts) !== 2 || !ctype_digit($parts[0])){
			return;
		}
		$text = base64_decode($parts[1], true);
		if($text === false){
			return;
		}

		[$start, $candidates, $usage] = $this->completer->complete($text);
		$reply = json_encode([$start, $candidates, $usage], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
		//if this fails the child is dead, which the next read will notice
		@fwrite($this->socket, $parts[0] . " " . base64_encode($reply) . "\n");
	}

	public function quit() : void{
		if($this->prompt !== null){
			$this->prompt->setLine(null);
			$this->mainLogger?->setConsolePrompt(null);
		}
		$this->shutdownSubprocess();
		if($this->savedTerminalMode !== null){
			//the child puts it back itself on SIGTERM, this is in case it got killed harder than that
			shell_exec("stty " . escapeshellarg($this->savedTerminalMode) . " 2>/dev/null");
		}
	}
}
