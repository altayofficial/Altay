<?php

declare(strict_types=1);

namespace pocketmine\crafting;

use PHPUnit\Framework\TestCase;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\block\utils\BannerPatternLayer;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\block\utils\DyeColor;
use pocketmine\item\VanillaItems;
use pocketmine\world\Position;

final class BannerDuplicateRecipeTest extends TestCase{

	public function testCopyNamedBanners() : void{
		$grid = new CraftingTableInventory(new Position(0, 0, 0, null));
		$blank = VanillaItems::BANNER()->setColor(DyeColor::WHITE);
		$original = (clone $blank)->setPatterns([
			new BannerPatternLayer(BannerPatternType::CROSS, DyeColor::RED),
			new BannerPatternLayer(BannerPatternType::BORDER, DyeColor::BLUE)
		])->setCustomName("Flag");
		$grid->setContents([1 => (clone $original)->setCount(3), 7 => (clone $blank)->setCount(2)]);

		$result = (clone $original)->setCount(2);
		$recipe = (new CraftingManager())->matchRecipe($grid, [$result]);
		self::assertInstanceOf(BannerDuplicateRecipe::class, $recipe);
		self::assertTrue($recipe->matchesCraftingGrid($grid));
		self::assertTrue($result->equalsExact($recipe->getResultsFor($grid)[0]));
		self::assertSame(3, $grid->getItem(1)->getCount());
		self::assertSame(2, $grid->getItem(7)->getCount());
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
