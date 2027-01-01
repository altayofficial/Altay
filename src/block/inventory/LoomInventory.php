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

use pocketmine\block\utils\BannerPatternLayer;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\inventory\SimpleInventory;
use pocketmine\inventory\TemporaryInventory;
use pocketmine\item\Banner;
use pocketmine\item\Dye;
use pocketmine\item\ItemTypeIds;
use pocketmine\world\Position;
use function count;

final class LoomInventory extends SimpleInventory implements BlockInventory, TemporaryInventory{
	use BlockInventoryTrait;

	public const SLOT_BANNER = 0;
	public const SLOT_DYE = 1;
	public const SLOT_PATTERN = 2;

	public function __construct(Position $holder, int $size = 3){
		$this->holder = $holder;
		parent::__construct($size);
	}

	public function getResult(BannerPatternType $type, int $count) : ?Banner{
		$banner = $this->getItem(self::SLOT_BANNER);
		$dye = $this->getItem(self::SLOT_DYE);
		if(!$banner instanceof Banner || !$dye instanceof Dye){
			return null;
		}
		if($count < 1 || $count > $banner->getCount() || $count > $dye->getCount()){
			return null;
		}
		$patterns = $banner->getPatterns();
		if(count($patterns) >= Banner::MAX_PATTERNS){
			return null;
		}

		$required = match($type){
			BannerPatternType::BRICKS => ItemTypeIds::FIELD_MASONED_BANNER_PATTERN,
			BannerPatternType::CREEPER => ItemTypeIds::CREEPER_BANNER_PATTERN,
			BannerPatternType::CURLY_BORDER => ItemTypeIds::BORDURE_INDENTED_BANNER_PATTERN,
			BannerPatternType::FLOW => ItemTypeIds::FLOW_BANNER_PATTERN,
			BannerPatternType::FLOWER => ItemTypeIds::FLOWER_BANNER_PATTERN,
			BannerPatternType::GLOBE => ItemTypeIds::GLOBE_BANNER_PATTERN,
			BannerPatternType::GUSTER => ItemTypeIds::GUSTER_BANNER_PATTERN,
			BannerPatternType::MOJANG => ItemTypeIds::MOJANG_BANNER_PATTERN,
			BannerPatternType::PIGLIN => ItemTypeIds::PIGLIN_BANNER_PATTERN,
			BannerPatternType::SKULL => ItemTypeIds::SKULL_BANNER_PATTERN,
			default => null
		};
		$template = $this->getItem(self::SLOT_PATTERN);
		if($required === null ? !$template->isNull() : $template->getTypeId() !== $required){
			return null;
		}

		$patterns[] = new BannerPatternLayer($type, $dye->getColor());
		return $banner->setPatterns($patterns)->setCount($count);
	}
}
