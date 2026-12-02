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

namespace pocketmine\network\mcpe\convert;

use PHPUnit\Framework\TestCase;
use pocketmine\entity\InvalidSkinException;
use pocketmine\network\mcpe\protocol\types\skin\SkinData;
use pocketmine\network\mcpe\protocol\types\skin\SkinImage;
use function str_repeat;
use function strlen;

final class LegacySkinAdapterTest extends TestCase{

	private const MAX_GEOMETRY_DATA_LENGTH = 256 * 1024;

	private static function skinDataWithGeometry(int $length, int $padding = 0) : SkinData{
		$geometryData = '{"a":"' . str_repeat("a", $length - 8) . '"' . str_repeat(" ", $padding) . '}';
		self::assertSame($length + $padding, strlen($geometryData));

		return new SkinData(
			"test",
			'{"geometry":{"default":"geometry.test"}}',
			new SkinImage(32, 64, str_repeat("\x00", 8192)),
			geometryData: $geometryData
		);
	}

	public function testGeometryAtTheLimitIsAccepted() : void{
		$skin = (new LegacySkinAdapter())->fromSkinData(self::skinDataWithGeometry(self::MAX_GEOMETRY_DATA_LENGTH));

		self::assertSame(self::MAX_GEOMETRY_DATA_LENGTH, strlen($skin->getGeometryData()));
	}

	public function testGeometryIsMeasuredOnceMinified() : void{
		$skin = (new LegacySkinAdapter())->fromSkinData(self::skinDataWithGeometry(1024, self::MAX_GEOMETRY_DATA_LENGTH));

		self::assertSame(1024, strlen($skin->getGeometryData()));
	}

	public function testGeometryOverTheLimitIsRejected() : void{
		$this->expectException(InvalidSkinException::class);

		(new LegacySkinAdapter())->fromSkinData(self::skinDataWithGeometry(self::MAX_GEOMETRY_DATA_LENGTH + 1));
	}
}
