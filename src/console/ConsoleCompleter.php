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

use pocketmine\command\CommandSender;
use pocketmine\lang\Translatable;
use pocketmine\Server;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function is_array;
use function mb_strlen;
use function sort;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use const PHP_INT_MAX;
use const SORT_STRING;

/**
 * Works out tab completions for the console line editor. Runs on the main thread, since it needs the command map and
 * the player list.
 *
 * @internal
 */
final class ConsoleCompleter{

	public function __construct(
		private Server $server,
		private CommandSender $sender
	){}

	/**
	 * Completes the word ending at the end of the given text (which is everything before the cursor).
	 *
	 * Returns the character offset where that word starts, the candidates for it, and a usage hint for the remaining
	 * arguments, if the command has one.
	 *
	 * @return array{int, list<string>, ?string}
	 */
	public function complete(string $text) : array{
		if(strpos($text, " ") === false){
			return [0, $this->completeCommandName($text), null];
		}

		$parts = explode(" ", $text, limit: PHP_INT_MAX);
		$word = $parts[count($parts) - 1];
		$wordStart = mb_strlen(substr($text, 0, strlen($text) - strlen($word)));

		$commandMap = $this->server->getCommandMap();
		$command = $commandMap->getCommand($parts[0], $this->sender->getCommandAliasMap());
		if($command === null || is_array($command) || !$command->testPermissionSilent($this->sender)){
			return [$wordStart, [], null];
		}

		$candidates = [];
		$lowerWord = strtolower($word);
		foreach($this->server->getOnlinePlayers() as $player){
			$name = $player->getName();
			if(str_starts_with(strtolower($name), $lowerWord)){
				//the command parser is quote aware, so names with spaces only make it through quoted
				$candidates[] = str_contains($name, " ") ? "\"$name\"" : $name;
			}
		}
		sort($candidates, SORT_STRING);

		$usage = null;
		if($word === ""){
			$usage = $this->getRemainingUsage($command->getUsage(), count($parts) - 2);
		}

		return [$wordStart, $candidates, $usage];
	}

	/**
	 * @return list<string>
	 */
	private function completeCommandName(string $prefix) : array{
		$commandMap = $this->server->getCommandMap();
		$globalAliasMap = $commandMap->getAliasMap();
		$senderAliasMap = $this->sender->getCommandAliasMap();
		$lowerPrefix = strtolower($prefix);
		//namespaced IDs are always valid, but they'd drown out everything else unless the user is actually typing one
		$includeIds = str_contains($prefix, ":");

		$candidates = [];
		foreach($commandMap->getUniqueCommands() as $command){
			if(!$command->testPermissionSilent($this->sender)){
				continue;
			}
			foreach($senderAliasMap->getMergedAliases($command->getId(), $globalAliasMap) as $alias){
				if(($includeIds || !str_contains($alias, ":")) && str_starts_with(strtolower($alias), $lowerPrefix)){
					$candidates[] = $alias;
				}
			}
		}
		$candidates = array_values(array_unique($candidates));
		sort($candidates, SORT_STRING);
		return $candidates;
	}

	private function getRemainingUsage(Translatable|string|null $usage, int $argIndex) : ?string{
		if($usage === null){
			return null;
		}
		if($usage instanceof Translatable){
			$usage = $this->sender->getLanguage()->translate($usage);
		}
		//usages look like "/gamemode <mode> [player]", sometimes with extra lines for other forms
		$tokens = explode(" ", explode("\n", $usage, 2)[0], limit: PHP_INT_MAX);
		if(str_starts_with($tokens[0], "/")){
			$tokens = array_slice($tokens, 1);
		}
		$remaining = implode(" ", array_slice($tokens, $argIndex));
		return $remaining !== "" ? $remaining : null;
	}
}
