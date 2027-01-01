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

namespace pocketmine\block\inventory;

use PHPUnit\Framework\TestCase;
use pocketmine\block\utils\BannerPatternLayer;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\block\utils\DyeColor;
use pocketmine\item\VanillaItems;
use pocketmine\world\Position;
use function array_fill;

final class LoomInventoryTest extends TestCase{

	private LoomInventory $loom;

	protected function setUp() : void{
		$this->loom = new LoomInventory(new Position(0, 0, 0, null));
		$this->loom->setItem(LoomInventory::SLOT_BANNER, VanillaItems::BANNER());
		$this->loom->setItem(LoomInventory::SLOT_DYE, VanillaItems::DYE()->setColor(DyeColor::BLUE));
	}

	public function testAppendLayerWithoutChangingInputs() : void{
		$base = new BannerPatternLayer(BannerPatternType::CROSS, DyeColor::RED);
		$banner = VanillaItems::BANNER()->setColor(DyeColor::WHITE)->setPatterns([$base])->setCustomName("Flag")->setCount(3);
		$dye = VanillaItems::DYE()->setColor(DyeColor::YELLOW)->setCount(2);
		$this->loom->setItem(LoomInventory::SLOT_BANNER, $banner);
		$this->loom->setItem(LoomInventory::SLOT_DYE, $dye);

		$result = $this->loom->getResult(BannerPatternType::BORDER, 2);
		self::assertNotNull($result);
		self::assertSame(2, $result->getCount());
		self::assertSame(DyeColor::WHITE, $result->getColor());
		self::assertSame("Flag", $result->getCustomName());
		self::assertEquals([$base, new BannerPatternLayer(BannerPatternType::BORDER, DyeColor::YELLOW)], $result->getPatterns());
		self::assertTrue($banner->equalsExact($this->loom->getItem(LoomInventory::SLOT_BANNER)));
		self::assertTrue($dye->equalsExact($this->loom->getItem(LoomInventory::SLOT_DYE)));
	}

	public function testBannerPatternsDoNotStack() : void{
		foreach([
			VanillaItems::BORDURE_INDENTED_BANNER_PATTERN(),
			VanillaItems::CREEPER_BANNER_PATTERN(),
			VanillaItems::FIELD_MASONED_BANNER_PATTERN(),
			VanillaItems::FLOW_BANNER_PATTERN(),
			VanillaItems::FLOWER_BANNER_PATTERN(),
			VanillaItems::GLOBE_BANNER_PATTERN(),
			VanillaItems::GUSTER_BANNER_PATTERN(),
			VanillaItems::MOJANG_BANNER_PATTERN(),
			VanillaItems::PIGLIN_BANNER_PATTERN(),
			VanillaItems::SKULL_BANNER_PATTERN()
		] as $item){
			self::assertSame(1, $item->getMaxStackSize());
		}
	}

	public function testPatternRequiresMatchingTemplate() : void{
		self::assertNull($this->loom->getResult(BannerPatternType::FLOW, 1));
		$flow = VanillaItems::FLOW_BANNER_PATTERN();
		$this->loom->setItem(LoomInventory::SLOT_PATTERN, $flow);
		self::assertNull($this->loom->getResult(BannerPatternType::BORDER, 1));
		self::assertNull($this->loom->getResult(BannerPatternType::GUSTER, 1));
		self::assertNotNull($this->loom->getResult(BannerPatternType::FLOW, 1));
		self::assertTrue($flow->equalsExact($this->loom->getItem(LoomInventory::SLOT_PATTERN)));

		$this->loom->setItem(LoomInventory::SLOT_PATTERN, VanillaItems::GUSTER_BANNER_PATTERN());
		$result = $this->loom->getResult(BannerPatternType::GUSTER, 1);
		self::assertNotNull($result);
		self::assertEquals([new BannerPatternLayer(BannerPatternType::GUSTER, DyeColor::BLUE)], $result->getPatterns());
	}

	public function testLayerLimit() : void{
		$layers = array_fill(0, 5, new BannerPatternLayer(BannerPatternType::CIRCLE, DyeColor::RED));
		$this->loom->setItem(LoomInventory::SLOT_BANNER, VanillaItems::BANNER()->setPatterns($layers));
		$result = $this->loom->getResult(BannerPatternType::BORDER, 1);
		self::assertNotNull($result);
		self::assertCount(6, $result->getPatterns());
		$this->loom->setItem(LoomInventory::SLOT_BANNER, $result);
		self::assertNull($this->loom->getResult(BannerPatternType::CROSS, 1));
	}

	public function testRepetitionsRequireEnoughBannersAndDye() : void{
		self::assertNull($this->loom->getResult(BannerPatternType::CIRCLE, 0));
		$this->loom->setItem(LoomInventory::SLOT_DYE, VanillaItems::DYE()->setCount(2));
		self::assertNull($this->loom->getResult(BannerPatternType::CIRCLE, 2));
		$this->loom->setItem(LoomInventory::SLOT_BANNER, VanillaItems::BANNER()->setCount(3));
		self::assertNull($this->loom->getResult(BannerPatternType::CIRCLE, 3));
	}
}
