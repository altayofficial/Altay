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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function hrtime;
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
	 */
	#[DataProvider("unencodableGeometryProvider")]
	public function testGeometryThatCannotBeReencodedIsRejected(string $geometryData) : void{
		$this->expectException(InvalidSkinException::class);

		self::skinWithGeometry($geometryData);
	}

	/**
	 * @return \Generator|string[][]
	 * @phpstan-return \Generator<string, array{string, string}, void, void>
	 */
	public static function looseGeometryProvider() : \Generator{
		yield "line comments" => ["{\n\t// the bones\n\t\"bones\": [1, 2] // done\n}", '{"bones":[1,2]}'];
		yield "block comments" => ['{"a": /* one */ 1, /** two **/ "b": []}', '{"a":1,"b":[]}'];
		yield "trailing commas" => ['{"a": [1, [2, 3,], {"b": 1,},],}', '{"a":[1,[2,3],{"b":1}]}'];
		yield "windows line endings" => ["{\r\n\t\"a\": 1, // one\r\n\t\"b\": [1,\r\n\t],\r\n}", '{"a":1,"b":[1]}'];
		yield "comment markers inside strings" => ['{"a": "http://x/* y */",}', '{"a":"http:\/\/x\/* y *\/"}'];
		yield "escaped quote and backslash inside strings" => ['{"a": "say \"hi\" // no", "b": "path\\\\",}', '{"a":"say \"hi\" \/\/ no","b":"path\\\\"}'];
		yield "line break inside a string" => ["{\"a\": \"one\ntwo\",}", '{"a":"one\ntwo"}'];
		yield "comment left open at the end" => ['{"a": 1} /* open', '{"a":1}'];
	}

	#[DataProvider("looseGeometryProvider")]
	public function testGeometryThatIsNotStrictJsonIsDecoded(string $geometryData, string $expected) : void{
		self::assertSame($expected, self::skinWithGeometry($geometryData)->getGeometryData());
	}

	/**
	 * @return \Generator|string[][]
	 * @phpstan-return \Generator<string, array{string}, void, void>
	 */
	public static function invalidGeometryProvider() : \Generator{
		yield "not json" => ["hello"];
		yield "only a comment" => ["// nothing"];
		yield "string left open" => ['{"a": "open'];
		yield "string left open on a backslash" => ['{"a": "open\\'];
		yield "comma with nothing before it" => [",]"];
	}

	#[DataProvider("invalidGeometryProvider")]
	public function testInvalidGeometryIsRejected(string $geometryData) : void{
		$this->expectException(InvalidSkinException::class);

		self::skinWithGeometry($geometryData);
	}

	/**
	 * The geometry of a login is decoded before the player has been authenticated, so geometry which isn't strict
	 * JSON must not keep the server busy for long whatever is in it.
	 */
	public function testLooseGeometryFullOfTrailingCommasIsDecodedInReasonableTime() : void{
		$geometryData = "[" . str_repeat("[1,],", 50000) . "[1]]";

		$start = hrtime(true);
		self::skinWithGeometry($geometryData);
		$seconds = (hrtime(true) - $start) / 1_000_000_000;

		self::assertLessThan(2.0, $seconds, "Decoding 250 KB of geometry took $seconds seconds");
	}

	public function testLooseGeometryTooLargeIsRejected() : void{
		$this->expectException(InvalidSkinException::class);

		self::skinWithGeometry("[" . str_repeat("[1,],", 300000) . "[1]]");
	}

	public function testStrictGeometryLargerThanTheLooseLimitIsDecoded() : void{
		$geometryData = "[" . str_repeat("[1],", 300000) . "[1]]";

		self::assertSame($geometryData, self::skinWithGeometry($geometryData)->getGeometryData());
	}
}
