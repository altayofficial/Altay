<?php

declare(strict_types=1);

namespace pocketmine\crafting;

use pocketmine\item\Banner;
use pocketmine\item\VanillaItems;
use function array_values;
use function count;

final class BannerDuplicateRecipe extends ShapelessRecipe{

	public static function fromGrid(CraftingGrid $grid) : ?self{
		$items = array_values($grid->getContents());
		if(count($items) !== 2){
			return null;
		}
		[$original, $blank] = $items;
		if(!$original instanceof Banner || !$blank instanceof Banner || $original->getColor() !== $blank->getColor()){
			return null;
		}
		$patterns = $original->getPatterns();
		if($patterns === [] || count($patterns) > Banner::MAX_PATTERNS || $blank->getPatterns() !== []){
			return null;
		}

		$copy = VanillaItems::BANNER()
			->setColor($original->getColor())
			->setPatterns($patterns)
			->setCustomName($original->getCustomName());
		if(!$copy->canStackWith($original)){
			return null;
		}
		return new self(
			[new ExactRecipeIngredient($copy), new ExactRecipeIngredient($blank->setCount(1))],
			[$copy->setCount(2)],
			ShapelessRecipeType::CRAFTING
		);
	}
}
