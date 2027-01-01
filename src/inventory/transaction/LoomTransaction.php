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

namespace pocketmine\inventory\transaction;

use pocketmine\block\inventory\LoomInventory;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\event\player\PlayerLoomEvent;
use pocketmine\inventory\transaction\action\DropItemAction;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Banner;
use pocketmine\player\Player;

final class LoomTransaction extends InventoryTransaction{

	public function __construct(
		Player $source,
		private readonly LoomInventory $loom,
		private readonly BannerPatternType $pattern,
		private readonly Banner $result
	){
		parent::__construct($source);
	}

	public function validate() : void{
		if($this->source->getCurrentWindow() !== $this->loom){
			throw new TransactionValidationException("Loom window changed");
		}

		$count = $this->result->getCount();
		$expected = $this->loom->getResult($this->pattern, $count);
		if($expected === null || !$expected->equalsExact($this->result)){
			throw new TransactionValidationException("Invalid loom result");
		}

		$this->squashDuplicateSlotChanges();
		$slots = [LoomInventory::SLOT_BANNER => true, LoomInventory::SLOT_DYE => true];
		$remaining = $count;
		foreach($this->actions as $action){
			if(!$action instanceof SlotChangeAction && !$action instanceof DropItemAction){
				throw new TransactionValidationException("Unexpected loom action");
			}
			$action->validate($this->source);
			$before = $action->getSourceItem();
			$after = $action->getTargetItem();
			if($action instanceof SlotChangeAction && $action->getInventory() === $this->loom){
				$slot = $action->getSlot();
				if(!isset($slots[$slot]) || $before->getCount() - $after->getCount() !== $count ||
					(!$after->isNull() && !$before->canStackWith($after))){
					throw new TransactionValidationException("Invalid loom ingredient change");
				}
				unset($slots[$slot]);
			}else{
				$added = $after->getCount() - $before->getCount();
				if($added <= 0 || !$after->canStackWith($this->result) || (!$before->isNull() && !$before->canStackWith($after))){
					throw new TransactionValidationException("Invalid loom output");
				}
				$remaining -= $added;
			}
		}
		if($slots !== []){
			throw new TransactionValidationException("Missing loom ingredients");
		}
		if($remaining !== 0){
			throw new TransactionValidationException("Incorrect loom output count");
		}
	}

	protected function callExecuteEvent() : bool{
		$event = new PlayerLoomEvent($this, $this->loom, $this->pattern, $this->result);
		$event->call();
		return !$event->isCancelled();
	}
}
