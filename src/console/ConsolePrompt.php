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

use pmmp\thread\ThreadSafe;

/**
 * Holds what the console line editor last drew on the input line, so log output coming from any thread can wipe the
 * line and put it back afterwards.
 *
 * @internal
 */
final class ConsolePrompt extends ThreadSafe{
	private ?string $line = null;

	/**
	 * Returns the rendered input line (escape sequences included), or null if the line editor isn't running.
	 */
	public function getLine() : ?string{
		return $this->line;
	}

	public function setLine(?string $line) : void{
		$this->line = $line;
	}
}
