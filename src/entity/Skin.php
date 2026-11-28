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

use pocketmine\utils\Limits;
use function implode;
use function in_array;
use function json_decode;
use function json_encode;
use function json_last_error;
use function json_last_error_msg;
use function preg_last_error_msg;
use function preg_replace_callback;
use function str_replace;
use function strlen;
use const JSON_ERROR_NONE;
use const JSON_THROW_ON_ERROR;

final class Skin{
	public const ACCEPTED_SKIN_SIZES = [
		64 * 32 * 4,
		64 * 64 * 4,
		128 * 64 * 4,
		128 * 128 * 4
	];

	/**
	 * Matches what has to go before geometry which isn't strict JSON can be decoded: comments, and commas left in
	 * front of a closing bracket. Strings are matched as well, so that nothing inside one is taken for either.
	 * Every alternative also ends at the end of the data, so that an unfinished string or comment is read once and
	 * not again from every quote or slash inside it.
	 */
	private const GEOMETRY_NON_JSON_REGEX = '~"(?:[^"\\\\]++|\\\\(?:.|\z))*+(?:"|\z)|//[^\n]*+|/\*(?:[^*]++|\*(?!/))*+(?:\*/|\z)|,(?=(?:\s++|//[^\n]*+|/\*(?:[^*]++|\*(?!/))*+\*/)*+[\]}])~s';

	private string $skinId;
	private string $skinData;
	private string $capeData;
	private string $geometryName;
	private string $geometryData;

	private static function checkLength(string $string, string $name, int $maxLength) : void{
		if(strlen($string) > $maxLength){
			throw new InvalidSkinException("$name must be at most $maxLength bytes, but have " . strlen($string) . " bytes");
		}
	}

	public function __construct(string $skinId, string $skinData, string $capeData = "", string $geometryName = "", string $geometryData = ""){
		self::checkLength($skinId, "Skin ID", Limits::INT16_MAX);
		self::checkLength($geometryName, "Geometry name", Limits::INT16_MAX);
		self::checkLength($geometryData, "Geometry data", Limits::INT32_MAX);

		if($skinId === ""){
			throw new InvalidSkinException("Skin ID must not be empty");
		}
		$len = strlen($skinData);
		if(!in_array($len, self::ACCEPTED_SKIN_SIZES, true)){
			throw new InvalidSkinException("Invalid skin data size $len bytes (allowed sizes: " . implode(", ", self::ACCEPTED_SKIN_SIZES) . ")");
		}
		if($capeData !== "" && strlen($capeData) !== 8192){
			throw new InvalidSkinException("Invalid cape data size " . strlen($capeData) . " bytes (must be exactly 8192 bytes)");
		}

		if($geometryData !== ""){
			$decodedGeometry = self::decodeGeometry($geometryData);

			/*
			 * Hack to cut down on network overhead due to skins, by un-pretty-printing geometry JSON.
			 *
			 * Mojang, some stupid reason, send every single model for every single skin in the selected skin-pack.
			 * Not only that, they are pretty-printed.
			 * TODO: find out what model crap can be safely dropped from the packet (unless it gets fixed first)
			 */
			try{
				$geometryData = json_encode($decodedGeometry, JSON_THROW_ON_ERROR);
			}catch(\JsonException $e){
				//a number too large for a float decodes to INF, which can't be encoded again
				throw new InvalidSkinException("Invalid geometry data: " . $e->getMessage(), 0, $e);
			}
		}

		$this->skinId = $skinId;
		$this->skinData = $skinData;
		$this->capeData = $capeData;
		$this->geometryName = $geometryName;
		$this->geometryData = $geometryData;
	}

	/**
	 * The game takes geometry with comments, trailing commas and line breaks inside strings, and some skins have
	 * them. Most don't, and those are decoded as they are.
	 *
	 * @throws InvalidSkinException
	 */
	private static function decodeGeometry(string $geometryData) : mixed{
		$decoded = json_decode($geometryData);
		if(json_last_error() === JSON_ERROR_NONE){
			return $decoded;
		}

		//this runs on whatever a client sends before it has logged in, so it has to stay linear in its size
		$strictJson = preg_replace_callback(
			self::GEOMETRY_NON_JSON_REGEX,
			static fn(array $match) : string => $match[0][0] === '"' ? str_replace(["\n", "\r"], ['\n', '\r'], $match[0]) : "",
			$geometryData
		);
		if($strictJson === null){
			throw new InvalidSkinException("Invalid geometry data: " . preg_last_error_msg());
		}
		$decoded = json_decode($strictJson);
		if(json_last_error() !== JSON_ERROR_NONE){
			throw new InvalidSkinException("Invalid geometry data: " . json_last_error_msg());
		}
		return $decoded;
	}

	public function getSkinId() : string{
		return $this->skinId;
	}

	public function getSkinData() : string{
		return $this->skinData;
	}

	public function getCapeData() : string{
		return $this->capeData;
	}

	public function getGeometryName() : string{
		return $this->geometryName;
	}

	public function getGeometryData() : string{
		return $this->geometryData;
	}
}
