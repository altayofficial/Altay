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

use pocketmine\network\mcpe\protocol\types\CompressionAlgorithm;
use pocketmine\utils\Utils;
use function ord;
use function strlen;
use function substr;
use function zstd_compress;
use function zstd_uncompress;

/**
 * Needs the zstd extension (kjdev/php-ext-zstd).
 */
final class ZstdCompressor implements Compressor{

	public const MIN_LEVEL = 1;
	public const MAX_LEVEL = 22;
	public const DEFAULT_LEVEL = 3;
	public const DEFAULT_THRESHOLD = 256;
	public const DEFAULT_MAX_DECOMPRESSION_SIZE = 8 * 1024 * 1024;

	private const FRAME_MAGIC = "\x28\xb5\x2f\xfd";

	public function __construct(
		private int $level,
		private ?int $minCompressionSize,
		private int $maxDecompressionSize
	){}

	public function getCompressionThreshold() : ?int{
		return $this->minCompressionSize;
	}

	public function getLevel() : int{
		return $this->level;
	}

	/**
	 * @throws DecompressionException
	 */
	public function decompress(string $payload) : string{
		$expectedSize = self::readFrameContentSize($payload);
		if($expectedSize === null){
			throw new DecompressionException("Zstd frame does not declare its content size");
		}
		if($expectedSize > $this->maxDecompressionSize){
			throw new DecompressionException("Zstd frame content size $expectedSize exceeds the limit of $this->maxDecompressionSize bytes");
		}

		$result = @zstd_uncompress($payload);
		if($result === false || strlen($result) !== $expectedSize){
			throw new DecompressionException("Failed to decompress data");
		}
		return $result;
	}

	public function compress(string $payload) : string{
		//zstd has no store mode, so the cheapest level stands in for zlib level 0
		$compressible = $this->minCompressionSize !== null && strlen($payload) >= $this->minCompressionSize;
		return Utils::assumeNotFalse(zstd_compress($payload, $compressible ? $this->level : self::MIN_LEVEL), "Zstd compression failed");
	}

	public function getNetworkId() : int{
		return CompressionAlgorithm::ZSTD;
	}

	/**
	 * zstd_uncompress() has no output limit, so the declared size is checked before anything gets inflated.
	 * Returns null if the frame is malformed or does not declare a content size.
	 */
	public static function readFrameContentSize(string $frame) : ?int{
		if(strlen($frame) < 5 || substr($frame, 0, 4) !== self::FRAME_MAGIC){
			return null;
		}
		$descriptor = ord($frame[4]);
		$fcsFlag = $descriptor >> 6;
		$singleSegment = ($descriptor & 0x20) !== 0;
		$dictIdSize = [0, 1, 2, 4][$descriptor & 0x03];
		$fcsSize = match($fcsFlag){
			0 => $singleSegment ? 1 : 0,
			1 => 2,
			2 => 4,
			default => 8
		};
		if($fcsSize === 0){
			return null;
		}

		$offset = 5 + ($singleSegment ? 0 : 1) + $dictIdSize;
		if(strlen($frame) < $offset + $fcsSize){
			return null;
		}
		if($fcsSize === 8 && ord($frame[$offset + 7]) >= 0x80){
			return null; //past PHP_INT_MAX, never a sane size anyway
		}
		$size = 0;
		for($i = $fcsSize - 1; $i >= 0; --$i){
			$size = ($size << 8) | ord($frame[$offset + $i]);
		}
		return $fcsSize === 2 ? $size + 256 : $size;
	}
}
