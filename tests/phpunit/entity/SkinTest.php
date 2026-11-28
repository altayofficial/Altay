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

namespace pocketmine\entity;

use PHPUnit\Framework\TestCase;
use function str_repeat;

final class SkinTest extends TestCase{

	private static function skinWithGeometry(string $geometryData) : Skin{
		return new Skin("test", str_repeat("\x00", Skin::ACCEPTED_SKIN_SIZES[0]), "", "geometry.test", $geometryData);
	}

	public function testGeometryIsMinified() : void{
		$skin = self::skinWithGeometry("{\n\t\"bones\": [1, 2]\n}");

		self::assertSame('{"bones":[1,2]}', $skin->getGeometryData());
	}

	/**
	 * @return \Generator|string[][]
	 * @phpstan-return \Generator<string, array{string}, void, void>
	 */
	public static function unencodableGeometryProvider() : \Generator{
		yield "number too large for a float" => ["[1e999]"];
		yield "negative number too large for a float" => ['{"bones":[{"pivot":[0,-1e999,0]}]}'];
	}

	/**
	 * A geometry which decodes but can't be encoded again has to be refused like any other bad skin. Anything
	 * else thrown from here is not caught by the login or skin change handlers.
	 *
	 * @dataProvider unencodableGeometryProvider
	 */
	public function testGeometryThatCannotBeReencodedIsRejected(string $geometryData) : void{
		$this->expectException(InvalidSkinException::class);

		self::skinWithGeometry($geometryData);
	}
}
