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

use pocketmine\utils\Utils;
use function array_map;
use function array_merge;
use function array_slice;
use function array_sum;
use function base64_decode;
use function base64_encode;
use function count;
use function escapeshellarg;
use function explode;
use function fclose;
use function fgets;
use function file;
use function file_put_contents;
use function fopen;
use function fread;
use function fwrite;
use function implode;
use function intdiv;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function max;
use function mb_check_encoding;
use function mb_str_split;
use function mb_strimwidth;
use function mb_strlen;
use function mb_strtolower;
use function mb_strwidth;
use function mb_substr;
use function microtime;
use function min;
use function ord;
use function pcntl_async_signals;
use function pcntl_signal;
use function rtrim;
use function shell_exec;
use function str_repeat;
use function str_starts_with;
use function stream_select;
use function strlen;
use function substr;
use function trim;
use const FILE_APPEND;
use const FILE_IGNORE_NEW_LINES;
use const FILE_SKIP_EMPTY_LINES;
use const SIG_IGN;
use const SIGHUP;
use const SIGINT;
use const SIGTERM;
use const SIGWINCH;
use const STDOUT;

/**
 * A small readline replacement for the console reader subprocess. It puts the terminal in non-canonical mode and does
 * the editing itself, asking the server for tab completions over the IPC socket.
 *
 * Only used on terminals that understand ANSI escape sequences (i.e. not Windows), and only when stdin is a tty.
 *
 * @internal
 */
final class ConsoleLineEditor{
	private const PROMPT = "> ";
	private const PROMPT_WIDTH = 2;
	private const HISTORY_LIMIT = 500;
	private const KEEPALIVE_INTERVAL = 1.0;

	private const COLOR_COMMAND = "\x1b[36m";
	private const COLOR_HINT = "\x1b[90m";
	private const COLOR_RESET = "\x1b[0m";

	/** @var resource */
	private $stdin;
	/** @var resource */
	private $terminal;
	/** @var resource */
	private $ipcIn;

	private string $savedTerminalMode;
	private string $pendingInput = "";
	private bool $skipNextLineFeed = false;
	private bool $resized = false;

	/** @var string[] */
	private array $chars = [];
	private int $cursor = 0;
	private int $scroll = 0;
	private int $columns = 80;

	/** @var string[] */
	private array $history = [];
	private int $historyIndex = 0;
	/** @var string[] */
	private array $historyDraft = [];

	private int $requestId = 0;
	private ?string $requestedText = null;
	/** @phpstan-var array{int, list<string>, ?string}|null */
	private ?array $completion = null;
	/** null if no tab is waiting on a completion, otherwise whether the key before it was also a tab */
	private ?bool $pendingTab = null;
	private bool $lastKeyWasTab = false;

	private string $lastSentPrompt = "";
	private float $lastIpcWrite = 0;

	public function __construct(
		private int $commandTokenSeed,
		private ?string $historyFile,
		private bool $colors
	){
		$this->stdin = Utils::assumeNotFalse(fopen("php://stdin", "rb"), "Opening stdin should never fail");
		$this->terminal = Utils::assumeNotFalse(fopen("/dev/tty", "wb"), "We checked stdin is a tty, so this should be openable");
		//proc_open() gave us a socket pair, so the same fd works in both directions
		$this->ipcIn = Utils::assumeNotFalse(fopen("php://fd/1", "rb"), "Opening our own stdout should never fail");

		$this->loadHistory();
		$this->historyIndex = count($this->history);
		$this->savedTerminalMode = trim((string) shell_exec("stty -g 2>/dev/null"));
	}

	/**
	 * Runs until the server goes away or we get told to stop. The terminal is restored on the way out.
	 */
	public function run() : void{
		pcntl_async_signals(true);
		//ctrl+c hits the whole process group, the server deals with it and terminates us when it's done
		pcntl_signal(SIGINT, SIG_IGN);
		pcntl_signal(SIGTERM, fn() => $this->shutdown());
		pcntl_signal(SIGHUP, fn() => $this->shutdown());
		pcntl_signal(SIGWINCH, function() : void{ $this->resized = true; });

		shell_exec("stty -icanon -echo min 1 time 0 2>/dev/null");
		$this->updateColumns();
		$this->draw();
		$this->requestCompletion();

		while(true){
			$read = [$this->stdin, $this->ipcIn];
			$write = $except = null;
			//this gets interrupted by signals, which is fine, the resize flag is checked below either way
			$count = @stream_select($read, $write, $except, 0, 200_000);

			if($this->resized){
				$this->resized = false;
				$this->updateColumns();
				$this->draw();
			}

			if($count !== false && $count > 0){
				foreach($read as $stream){
					if($stream === $this->stdin){
						$data = fread($this->stdin, 4096);
						if($data === false || $data === ""){
							//terminal is gone, nothing left for us to do
							$this->shutdown();
						}
						$this->handleInput($data);
					}else{
						$line = fgets($this->ipcIn);
						if($line === false){
							$this->shutdown();
						}
						$this->handleReply(rtrim($line, "\n"));
					}
				}
			}

			if(microtime(true) - $this->lastIpcWrite >= self::KEEPALIVE_INTERVAL){
				//the parent might have been killed without closing the socket, and only a failed write tells us that
				$this->sendRaw("");
			}
		}
	}

	private function shutdown() : never{
		@fwrite($this->terminal, "\r\x1b[2K");
		if($this->savedTerminalMode !== ""){
			shell_exec("stty " . escapeshellarg($this->savedTerminalMode) . " 2>/dev/null");
		}
		exit(0);
	}

	private function updateColumns() : void{
		$size = trim((string) shell_exec("stty size 2>/dev/null"));
		$parts = explode(" ", $size, 3);
		if(count($parts) === 2 && (int) $parts[1] > 0){
			$this->columns = (int) $parts[1];
		}
	}

	private function handleInput(string $data) : void{
		$buffer = $this->pendingInput . $data;
		$length = strlen($buffer);
		$offset = 0;
		while($offset < $length){
			$byte = ord($buffer[$offset]);

			if($byte === 0x1b){
				$sequenceLength = self::getEscapeSequenceLength($buffer, $offset);
				if($sequenceLength === 0){
					break;
				}
				$this->handleEscapeSequence(substr($buffer, $offset, $sequenceLength));
				$offset += $sequenceLength;
				continue;
			}

			if($byte < 0x20 || $byte === 0x7f){
				$this->handleControlKey($byte);
				$offset++;
				continue;
			}

			$charLength = $byte >= 0xf0 ? 4 : ($byte >= 0xe0 ? 3 : ($byte >= 0xc0 ? 2 : 1));
			if($offset + $charLength > $length){
				break;
			}
			$char = substr($buffer, $offset, $charLength);
			$offset += $charLength;
			$this->lastKeyWasTab = false;
			$this->skipNextLineFeed = false;
			if(mb_check_encoding($char, 'UTF-8')){
				$this->insert([$char]);
			}
		}
		$this->pendingInput = substr($buffer, $offset);

		$this->draw();
		$this->requestCompletion();
	}

	/**
	 * Returns the length of the escape sequence starting at the given offset, or 0 if it's cut off and we need to wait
	 * for more input.
	 */
	private static function getEscapeSequenceLength(string $buffer, int $offset) : int{
		$length = strlen($buffer);
		if($offset + 1 >= $length){
			//keys arrive in one read, so a trailing ESC on its own is just the escape key
			return 1;
		}
		$next = $buffer[$offset + 1];
		if($next !== "[" && $next !== "O"){
			return 2; //alt+key
		}
		for($i = $offset + 2; $i < $length && $i < $offset + 16; $i++){
			$byte = ord($buffer[$i]);
			if($byte >= 0x40 && $byte <= 0x7e){
				return $i - $offset + 1;
			}
		}
		return $length - $offset >= 16 ? $length - $offset : 0;
	}

	private function handleEscapeSequence(string $sequence) : void{
		$this->lastKeyWasTab = false;
		$this->skipNextLineFeed = false;
		match($sequence){
			"\x1b[A", "\x1bOA" => $this->historyPrevious(),
			"\x1b[B", "\x1bOB" => $this->historyNext(),
			"\x1b[C", "\x1bOC" => $this->cursor = min(count($this->chars), $this->cursor + 1),
			"\x1b[D", "\x1bOD" => $this->cursor = max(0, $this->cursor - 1),
			"\x1b[H", "\x1bOH", "\x1b[1~", "\x1b[7~" => $this->cursor = 0,
			"\x1b[F", "\x1bOF", "\x1b[4~", "\x1b[8~" => $this->cursor = count($this->chars),
			"\x1b[3~" => $this->deleteRange($this->cursor, $this->cursor + 1),
			"\x1b[1;5C", "\x1b[1;3C", "\x1bf" => $this->cursor = $this->findWordEnd(),
			"\x1b[1;5D", "\x1b[1;3D", "\x1bb" => $this->cursor = $this->findWordStart(),
			default => null
		};
	}

	private function handleControlKey(int $byte) : void{
		$wasTab = $this->lastKeyWasTab;
		$this->lastKeyWasTab = false;
		if($byte !== 0x0a){
			$this->skipNextLineFeed = false;
		}
		match($byte){
			0x01 => $this->cursor = 0, //ctrl+a
			0x02 => $this->cursor = max(0, $this->cursor - 1), //ctrl+b
			0x04 => $this->deleteRange($this->cursor, $this->cursor + 1), //ctrl+d
			0x05 => $this->cursor = count($this->chars), //ctrl+e
			0x06 => $this->cursor = min(count($this->chars), $this->cursor + 1), //ctrl+f
			0x08, 0x7f => $this->deleteRange($this->cursor - 1, $this->cursor), //backspace
			0x09 => $this->tab($wasTab),
			0x0a, 0x0d => $this->enter($byte),
			0x0b => $this->deleteRange($this->cursor, count($this->chars)), //ctrl+k
			0x0c => $this->writeTerminal("\x1b[H\x1b[2J"), //ctrl+l
			0x15 => $this->deleteRange(0, $this->cursor), //ctrl+u
			0x17 => $this->deleteRange($this->findWordStart(), $this->cursor), //ctrl+w
			default => null
		};
	}

	/**
	 * @param string[] $chars
	 */
	private function insert(array $chars) : void{
		$this->chars = array_merge(array_slice($this->chars, 0, $this->cursor), $chars, array_slice($this->chars, $this->cursor));
		$this->cursor += count($chars);
	}

	private function deleteRange(int $start, int $end) : void{
		$start = max(0, $start);
		$end = min(count($this->chars), $end);
		if($start >= $end){
			return;
		}
		$this->chars = array_merge(array_slice($this->chars, 0, $start), array_slice($this->chars, $end));
		$this->cursor = $start;
	}

	private function findWordStart() : int{
		$i = $this->cursor;
		while($i > 0 && $this->chars[$i - 1] === " "){
			$i--;
		}
		while($i > 0 && $this->chars[$i - 1] !== " "){
			$i--;
		}
		return $i;
	}

	private function findWordEnd() : int{
		$i = $this->cursor;
		$count = count($this->chars);
		while($i < $count && $this->chars[$i] === " "){
			$i++;
		}
		while($i < $count && $this->chars[$i] !== " "){
			$i++;
		}
		return $i;
	}

	private function enter(int $byte) : void{
		if($byte === 0x0a && $this->skipNextLineFeed){
			//\r\n from a paste or a terminal with icrnl off, we already submitted on the \r
			$this->skipNextLineFeed = false;
			return;
		}
		$this->skipNextLineFeed = $byte === 0x0d;

		$line = implode("", $this->chars);
		//leave the submitted line on screen like a normal shell would, minus the hint
		$this->writeTerminal("\r\x1b[2K" . self::PROMPT . $this->highlight($this->chars) . "\r\n");

		$this->chars = [];
		$this->cursor = 0;
		$this->scroll = 0;
		$this->historyDraft = [];
		$this->pendingTab = null;

		if(trim($line) !== ""){
			$this->addHistory($line);
			$this->send(ConsoleReaderChildProcessUtils::MESSAGE_COMMAND . $line);
		}
		$this->historyIndex = count($this->history);
	}

	private function tab(bool $wasTab) : void{
		if($this->completion === null){
			//the server hasn't answered for this text yet, finish the tab when it does
			$this->pendingTab = $wasTab;
			return;
		}
		$this->pendingTab = null;

		[$start, $candidates] = $this->completion;
		if(count($candidates) === 0 || $start > $this->cursor){
			return;
		}
		$word = implode("", array_slice($this->chars, $start, $this->cursor - $start));

		if(count($candidates) === 1){
			$suffix = ($this->chars[$this->cursor] ?? null) === " " ? "" : " ";
			$this->replaceWord($start, $candidates[0] . $suffix);
			return;
		}

		$prefix = self::getCommonPrefix($candidates);
		if(mb_strlen($prefix) > mb_strlen($word)){
			$this->replaceWord($start, $prefix);
		}elseif($wasTab){
			$this->listCandidates($candidates);
		}else{
			$this->lastKeyWasTab = true;
		}
	}

	/**
	 * @param string[] $candidates
	 */
	private static function getCommonPrefix(array $candidates) : string{
		$prefix = mb_str_split($candidates[0]);
		foreach($candidates as $candidate){
			$chars = mb_str_split($candidate);
			$length = 0;
			$max = min(count($prefix), count($chars));
			while($length < $max && mb_strtolower($prefix[$length]) === mb_strtolower($chars[$length])){
				$length++;
			}
			$prefix = array_slice($prefix, 0, $length);
		}
		return implode("", $prefix);
	}

	private function replaceWord(int $start, string $replacement) : void{
		$this->deleteRange($start, $this->cursor);
		$this->insert(mb_str_split($replacement));
	}

	/**
	 * @phpstan-param non-empty-list<string> $candidates
	 */
	private function listCandidates(array $candidates) : void{
		$cellWidth = max(array_map(mb_strwidth(...), $candidates)) + 2;
		$perRow = max(1, intdiv($this->columns, $cellWidth));

		$output = "\r\x1b[2K" . self::PROMPT . $this->highlight($this->chars) . "\r\n";
		foreach($candidates as $i => $candidate){
			$output .= $candidate;
			if(($i + 1) % $perRow === 0 || $i === count($candidates) - 1){
				$output .= "\r\n";
			}else{
				$output .= str_repeat(" ", $cellWidth - mb_strwidth($candidate));
			}
		}
		$this->writeTerminal($output);
	}

	private function historyPrevious() : void{
		if($this->historyIndex === 0){
			return;
		}
		if($this->historyIndex === count($this->history)){
			$this->historyDraft = $this->chars;
		}
		$this->historyIndex--;
		$this->chars = mb_str_split($this->history[$this->historyIndex]);
		$this->cursor = count($this->chars);
	}

	private function historyNext() : void{
		if($this->historyIndex >= count($this->history)){
			return;
		}
		$this->historyIndex++;
		$this->chars = $this->historyIndex === count($this->history) ? $this->historyDraft : mb_str_split($this->history[$this->historyIndex]);
		$this->cursor = count($this->chars);
	}

	private function loadHistory() : void{
		if($this->historyFile === null || !is_file($this->historyFile)){
			return;
		}
		$lines = @file($this->historyFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		if($lines === false){
			return;
		}
		$this->history = array_slice($lines, -self::HISTORY_LIMIT);
		if(count($lines) > self::HISTORY_LIMIT){
			@file_put_contents($this->historyFile, implode("\n", $this->history) . "\n");
		}
	}

	private function addHistory(string $line) : void{
		if(($this->history[count($this->history) - 1] ?? null) === $line){
			return;
		}
		$this->history[] = $line;
		if(count($this->history) > self::HISTORY_LIMIT){
			$this->history = array_slice($this->history, -self::HISTORY_LIMIT);
		}
		if($this->historyFile !== null){
			//this only grows by appending, it's trimmed back down next time it's loaded
			@file_put_contents($this->historyFile, $line . "\n", FILE_APPEND);
		}
	}

	private function requestCompletion() : void{
		$text = implode("", array_slice($this->chars, 0, $this->cursor));
		if($text === $this->requestedText){
			return;
		}
		$this->requestedText = $text;
		$this->completion = null;
		$this->requestId++;
		$this->send(ConsoleReaderChildProcessUtils::MESSAGE_COMPLETE . $this->requestId . " " . base64_encode($text));
	}

	private function handleReply(string $line) : void{
		$parts = explode(" ", $line, 2);
		if(count($parts) !== 2 || (int) $parts[0] !== $this->requestId){
			return; //stale, the text changed since we asked
		}
		$json = base64_decode($parts[1], true);
		$data = $json !== false ? json_decode($json, true) : null;
		if(!is_array($data) || !is_int($data[0] ?? null) || !is_array($data[1] ?? null)){
			return;
		}
		$usage = $data[2] ?? null;
		$candidates = [];
		foreach($data[1] as $candidate){
			if(is_string($candidate) && $candidate !== ""){
				$candidates[] = $candidate;
			}
		}
		$this->completion = [$data[0], $candidates, is_string($usage) ? $usage : null];

		if($this->pendingTab !== null){
			$this->tab($this->pendingTab);
			$this->requestCompletion();
		}
		$this->draw();
	}

	private function getHint() : string{
		if($this->completion === null || $this->cursor !== count($this->chars) || count($this->chars) === 0){
			return "";
		}
		[$start, $candidates, $usage] = $this->completion;
		$word = implode("", array_slice($this->chars, $start));

		if($word === ""){
			return $usage ?? "";
		}
		$first = $candidates[0] ?? null;
		if($first !== null && mb_strlen($first) > mb_strlen($word) && str_starts_with(mb_strtolower($first), mb_strtolower($word))){
			return mb_substr($first, mb_strlen($word));
		}
		return "";
	}

	/**
	 * @param string[] $chars
	 */
	private function highlight(array $chars, int $offset = 0) : string{
		if(!$this->colors){
			return implode("", $chars);
		}
		$output = "";
		$inCommand = true;
		for($i = 0; $i < $offset; $i++){
			if($this->chars[$i] === " "){
				$inCommand = false;
				break;
			}
		}
		if($inCommand){
			$output .= self::COLOR_COMMAND;
		}
		foreach($chars as $char){
			if($inCommand && $char === " "){
				$inCommand = false;
				$output .= self::COLOR_RESET;
			}
			$output .= $char;
		}
		return $inCommand ? $output . self::COLOR_RESET : $output;
	}

	private function draw() : void{
		$widths = array_map(mb_strwidth(...), $this->chars);
		//leave the last column free, some terminals wrap as soon as it's written to
		$available = max(1, $this->columns - self::PROMPT_WIDTH - 1);

		if($this->cursor < $this->scroll){
			$this->scroll = $this->cursor;
		}
		while($this->scroll < $this->cursor && array_sum(array_slice($widths, $this->scroll, $this->cursor - $this->scroll)) > $available){
			$this->scroll++;
		}
		if($this->scroll > 0 && array_sum(array_slice($widths, $this->scroll)) < $available){
			//the line got shorter, scroll back as far as it fits
			while($this->scroll > 0 && array_sum(array_slice($widths, $this->scroll - 1)) <= $available){
				$this->scroll--;
			}
		}

		$used = 0;
		$end = $this->scroll;
		$count = count($this->chars);
		while($end < $count && $used + $widths[$end] <= $available){
			$used += $widths[$end];
			$end++;
		}

		$line = self::PROMPT . $this->highlight(array_slice($this->chars, $this->scroll, $end - $this->scroll), $this->scroll);
		if($end === $count){
			$hint = $this->getHint();
			if($hint !== "" && $available - $used > 0){
				$hint = mb_strimwidth($hint, 0, $available - $used);
				$line .= $this->colors ? self::COLOR_HINT . $hint . self::COLOR_RESET : $hint;
			}
		}

		$cursorColumn = self::PROMPT_WIDTH + array_sum(array_slice($widths, $this->scroll, $this->cursor - $this->scroll));
		$line .= "\r\x1b[{$cursorColumn}C";

		$this->writeTerminal("\r\x1b[2K" . $line);
		if($line !== $this->lastSentPrompt){
			$this->lastSentPrompt = $line;
			$this->send(ConsoleReaderChildProcessUtils::MESSAGE_PROMPT . base64_encode($line));
		}
	}

	private function writeTerminal(string $data) : void{
		@fwrite($this->terminal, $data);
	}

	private function send(string $message) : void{
		$this->sendRaw(ConsoleReaderChildProcessUtils::createMessage($message, $this->commandTokenSeed));
	}

	private function sendRaw(string $message) : void{
		$this->lastIpcWrite = microtime(true);
		if(@fwrite(STDOUT, $message . "\n") === false){
			$this->shutdown();
		}
	}

	public function __destruct(){
		fclose($this->stdin);
		fclose($this->terminal);
		fclose($this->ipcIn);
	}
}
