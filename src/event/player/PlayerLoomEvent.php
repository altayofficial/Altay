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

namespace pocketmine\event\player;

use pocketmine\block\inventory\LoomInventory;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\inventory\transaction\LoomTransaction;
use pocketmine\item\Banner;

class PlayerLoomEvent extends PlayerEvent implements Cancellable{
	use CancellableTrait;

	public function __construct(
		private readonly LoomTransaction $transaction,
		private readonly LoomInventory $inventory,
		private readonly BannerPatternType $pattern,
		private readonly Banner $result
	){
		$this->player = $transaction->getSource();
	}

	public function getTransaction() : LoomTransaction{
		return $this->transaction;
	}

	public function getInventory() : LoomInventory{
		return $this->inventory;
	}

	public function getPattern() : BannerPatternType{
		return $this->pattern;
	}

	public function getResult() : Banner{
		return clone $this->result;
	}
}
