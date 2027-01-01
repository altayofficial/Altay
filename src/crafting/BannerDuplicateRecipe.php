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

namespace pocketmine\crafting;

use pocketmine\item\Banner;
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
		if($original->getPatterns() === [] || $blank->getPatterns() !== []){
			return null;
		}

		return new self(
			[new ExactRecipeIngredient($original->setCount(1)), new ExactRecipeIngredient($blank->setCount(1))],
			[(clone $original)->setCount(2)],
			ShapelessRecipeType::CRAFTING
		);
	}
}
