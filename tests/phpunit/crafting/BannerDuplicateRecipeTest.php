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

use PHPUnit\Framework\TestCase;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\block\utils\BannerPatternLayer;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\block\utils\DyeColor;
use pocketmine\item\VanillaItems;
use pocketmine\world\Position;
use function array_fill;

final class BannerDuplicateRecipeTest extends TestCase{

	public function testCopyPreservesBannerData() : void{
		$grid = new CraftingTableInventory(new Position(0, 0, 0, null));
		$blank = VanillaItems::BANNER()->setColor(DyeColor::WHITE);
		$original = (clone $blank)->setPatterns([
			new BannerPatternLayer(BannerPatternType::CROSS, DyeColor::RED),
			new BannerPatternLayer(BannerPatternType::BORDER, DyeColor::BLUE)
		])->setCustomName("Flag")->setLore(["Red cross", "Blue border"]);
		$original->getNamedTag()->setString("Owner", "Alex");
		$grid->setContents([1 => (clone $original)->setCount(3), 7 => (clone $blank)->setCount(2)]);

		$result = (clone $original)->setCount(2);
		$recipe = (new CraftingManager())->matchRecipe($grid, [$result]);
		self::assertInstanceOf(BannerDuplicateRecipe::class, $recipe);
		self::assertTrue($recipe->matchesCraftingGrid($grid));
		self::assertTrue($result->equalsExact($recipe->getResultsFor($grid)[0]));
		self::assertSame(3, $grid->getItem(1)->getCount());
		self::assertSame(2, $grid->getItem(7)->getCount());
	}

	public function testCopyPreservesLayersBeyondLoomLimit() : void{
		$grid = new CraftingTableInventory(new Position(0, 0, 0, null));
		$blank = VanillaItems::BANNER();
		$original = (clone $blank)->setPatterns(array_fill(0, 7, new BannerPatternLayer(BannerPatternType::CROSS, DyeColor::RED)));
		$grid->setContents([$original, $blank]);

		$recipe = BannerDuplicateRecipe::fromGrid($grid);
		self::assertNotNull($recipe);
		self::assertTrue((clone $original)->setCount(2)->equalsExact($recipe->getResultsFor($grid)[0]));
	}

	public function testRequiresOneBlankBannerOfTheSameColor() : void{
		$grid = new CraftingTableInventory(new Position(0, 0, 0, null));
		$blank = VanillaItems::BANNER()->setColor(DyeColor::WHITE);
		$original = (clone $blank)->setPatterns([new BannerPatternLayer(BannerPatternType::FLOW, DyeColor::RED)]);

		$grid->setContents([$blank, $blank]);
		self::assertNull(BannerDuplicateRecipe::fromGrid($grid));
		$grid->setContents([$original, $original]);
		self::assertNull(BannerDuplicateRecipe::fromGrid($grid));
		$grid->setContents([$original, (clone $blank)->setColor(DyeColor::BLACK)]);
		self::assertNull(BannerDuplicateRecipe::fromGrid($grid));
		$grid->setContents([$original, $blank, $blank]);
		self::assertNull(BannerDuplicateRecipe::fromGrid($grid));
	}
}
