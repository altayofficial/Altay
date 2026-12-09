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

namespace pocketmine\network\mcpe\compression;

use PHPUnit\Framework\TestCase;
use function extension_loaded;
use function str_repeat;
use function zstd_compress;

class ZstdCompressorTest extends TestCase{

	private const MAGIC = "\x28\xb5\x2f\xfd";

	public function testSingleSegmentOneByteSize() : void{
		self::assertSame(200, ZstdCompressor::readFrameContentSize(self::MAGIC . "\x20" . "\xc8"));
	}

	public function testTwoByteSizeIsOffsetBy256() : void{
		//window descriptor byte comes before the size since single segment is off
		self::assertSame(256 + 0x0102, ZstdCompressor::readFrameContentSize(self::MAGIC . "\x40" . "\x00" . "\x02\x01"));
	}

	public function testFourByteSizeAfterDictionaryId() : void{
		self::assertSame(0x01020304, ZstdCompressor::readFrameContentSize(self::MAGIC . "\xa1" . "\x07" . "\x04\x03\x02\x01"));
	}

	public function testMissingContentSize() : void{
		self::assertNull(ZstdCompressor::readFrameContentSize(self::MAGIC . "\x00" . "\x00"));
	}

	public function testHugeEightByteSize() : void{
		self::assertNull(ZstdCompressor::readFrameContentSize(self::MAGIC . "\xe0" . "\xff\xff\xff\xff\xff\xff\xff\xff"));
	}

	public function testBadMagicOrTruncated() : void{
		self::assertNull(ZstdCompressor::readFrameContentSize("abcdef"));
		self::assertNull(ZstdCompressor::readFrameContentSize(self::MAGIC . "\x80"));
	}

	public function testDecompressRejectsOversizedFrame() : void{
		$compressor = new ZstdCompressor(3, 0, 100);
		$this->expectException(DecompressionException::class);
		$compressor->decompress(self::MAGIC . "\x20" . "\xc8");
	}

	public function testRoundTrip() : void{
		if(!extension_loaded("zstd")){
			self::markTestSkipped("zstd extension is not loaded");
		}
		$compressor = new ZstdCompressor(3, 0, ZstdCompressor::DEFAULT_MAX_DECOMPRESSION_SIZE);
		$payload = str_repeat("altay", 1000);
		self::assertSame($payload, $compressor->decompress($compressor->compress($payload)));
	}

	public function testRejectsFrameOverLimit() : void{
		if(!extension_loaded("zstd")){
			self::markTestSkipped("zstd extension is not loaded");
		}
		$compressor = new ZstdCompressor(3, 0, 1000);
		$this->expectException(DecompressionException::class);
		$compressor->decompress((string) zstd_compress(str_repeat("a", 5000)));
	}
}
