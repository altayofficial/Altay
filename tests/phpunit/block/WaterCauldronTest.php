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

namespace pocketmine\block;

use PHPUnit\Framework\TestCase;
use pocketmine\block\utils\BannerPatternLayer;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\block\utils\DyeColor;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\World;

final class WaterCauldronTest extends TestCase{

	public function testWashingRemovesOneLayerFromOneBanner() : void{
		$world = self::createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$cauldron = VanillaBlocks::WATER_CAULDRON()->setFillLevel(3);
		$cauldron->position($world, 0, 0, 0);
		$base = new BannerPatternLayer(BannerPatternType::CROSS, DyeColor::RED);
		$banner = VanillaItems::BANNER()->setPatterns([$base, new BannerPatternLayer(BannerPatternType::FLOW, DyeColor::BLUE)]);
		$stack = (clone $banner)->setCount(3);
		$returned = [];

		$cauldron->onInteract($stack, Facing::UP, new Vector3(0, 0, 0), null, $returned);

		self::assertSame(2, $cauldron->getFillLevel());
		self::assertTrue($stack->equalsExact((clone $banner)->setCount(2)));
		self::assertCount(1, $returned);
		self::assertTrue($returned[0]->equalsExact($banner->setPatterns([$base])));
	}
}
