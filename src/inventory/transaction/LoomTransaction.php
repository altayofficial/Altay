<?php

declare(strict_types=1);

namespace pocketmine\inventory\transaction;

use pocketmine\block\inventory\LoomInventory;
use pocketmine\crafting\ExactRecipeIngredient;
use pocketmine\crafting\ShapelessRecipe;
use pocketmine\crafting\ShapelessRecipeType;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Banner;
use pocketmine\player\Player;

final class LoomTransaction extends CraftingTransaction{

	public function __construct(Player $source, private readonly LoomInventory $loom, Banner $result){
		$recipe = new ShapelessRecipe([
			new ExactRecipeIngredient($loom->getItem(LoomInventory::SLOT_BANNER)->setCount(1)),
			new ExactRecipeIngredient($loom->getItem(LoomInventory::SLOT_DYE)->setCount(1))
		], [(clone $result)->setCount(1)], ShapelessRecipeType::CRAFTING);
		parent::__construct($source, $source->getServer()->getCraftingManager(), [], $recipe, $result->getCount());
	}

	public function validate() : void{
		if($this->source->getCurrentWindow() !== $this->loom){
			throw new TransactionValidationException("Loom window changed");
		}

		parent::validate();
		$slots = [LoomInventory::SLOT_BANNER => true, LoomInventory::SLOT_DYE => true];
		foreach($this->actions as $action){
			if(!$action instanceof SlotChangeAction || $action->getInventory() !== $this->loom){
				continue;
			}
			$slot = $action->getSlot();
			$before = $action->getSourceItem();
			$after = $action->getTargetItem();
			if(!isset($slots[$slot]) ||
				$before->getCount() - $after->getCount() !== $this->repetitions ||
				(!$after->isNull() && !$before->canStackWith($after))){
				throw new TransactionValidationException("Invalid loom ingredient change");
			}
			unset($slots[$slot]);
		}
		if($slots !== []){
			throw new TransactionValidationException("Missing loom ingredients");
		}
	}
}
