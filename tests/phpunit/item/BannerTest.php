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

namespace pocketmine\item;

use PHPUnit\Framework\TestCase;
use pocketmine\block\tile\Banner as TileBanner;
use pocketmine\block\utils\BannerPatternLayer;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\crafting\ExactRecipeIngredient;
use pocketmine\inventory\SimpleInventory;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\convert\TypeConverter;
use function assert;

final class BannerTest extends TestCase{

	public function testBlankBannerMatchesWithoutTags() : void{
		$blank = VanillaItems::BANNER();
		$named = (clone $blank)->setCustomName("Flag");
		$inventory = new SimpleInventory(1);
		$inventory->setItem(0, $named);

		self::assertFalse($blank->hasNamedTag());
		self::assertTrue((new ExactRecipeIngredient($blank))->accepts($named));
		self::assertTrue($inventory->contains($blank));
		$inventory->remove($blank);
		self::assertTrue($inventory->isSlotEmpty(0));
	}

	public function testNormalBannerTypeIsOnlyAddedToNetworkData() : void{
		$blank = VanillaItems::BANNER();
		$tag = CompoundTag::create()->setInt(TileBanner::TAG_TYPE, TileBanner::TYPE_NORMAL);
		self::assertTrue($blank->canStackWith((clone $blank)->setNamedTag($tag)));

		$converter = TypeConverter::getInstance();
		$stack = $converter->coreItemStackToNet($blank);
		$nbt = $converter->deserializeItemStackExtraData($stack->getRawExtraData(), $stack->getId())->getNbt();
		self::assertSame(TileBanner::TYPE_NORMAL, $nbt?->getInt(TileBanner::TAG_TYPE));
		self::assertFalse($blank->hasNamedTag());
		self::assertTrue($blank->equalsExact($converter->netItemStackToCore($stack)));

		$custom = (clone $blank)->setNamedTag($tag->setString("Owner", "Alex"));
		self::assertFalse($blank->canStackWith($custom));
		self::assertTrue($custom->equalsExact($converter->netItemStackToCore($converter->coreItemStackToNet($custom))));
		self::assertSame("Alex", $custom->getNamedTag()->getString("Owner"));
	}

	public function testBannerPatternSaveRestore() : void{
		$item = VanillaBlocks::BANNER()->asItem();
		assert($item instanceof Banner);
		$item->setPatterns([
			new BannerPatternLayer(BannerPatternType::FLOWER, DyeColor::RED)
		]);
		$data = $item->nbtSerialize();

		$item2 = Item::nbtDeserialize($data);
		self::assertTrue($item->equalsExact($item2));
		self::assertInstanceOf(Banner::class, $item2);
		$patterns = $item2->getPatterns();
		self::assertCount(1, $patterns);
		self::assertTrue(BannerPatternType::FLOWER === $patterns[0]->getType());
	}
}
