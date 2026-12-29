<?php

declare(strict_types=1);

namespace pocketmine\data\bedrock\block\upgrade;

use pocketmine\data\bedrock\block\BlockStateNames;
use pocketmine\data\bedrock\block\BlockTypeNames;
use pocketmine\nbt\tag\ByteTag;

final class RepeaterLockUpgradeSchema{

	public const SCHEMA_ID = 10002;

	private function __construct(){
	}

	public static function create() : BlockStateUpgradeSchema{
		$schema = new BlockStateUpgradeSchema(1, 26, 60, 0, self::SCHEMA_ID);
		$schema->addedProperties[BlockTypeNames::POWERED_REPEATER][BlockStateNames::LOCKED] = new ByteTag(0);
		$schema->addedProperties[BlockTypeNames::UNPOWERED_REPEATER][BlockStateNames::LOCKED] = new ByteTag(0);
		return $schema;
	}
}
