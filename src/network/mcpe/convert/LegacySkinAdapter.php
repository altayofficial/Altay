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

use pocketmine\entity\InvalidSkinException;
use pocketmine\entity\Skin;
use pocketmine\network\mcpe\protocol\types\skin\SkinData;
use pocketmine\network\mcpe\protocol\types\skin\SkinImage;
use pocketmine\utils\Limits;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function random_bytes;
use function str_ends_with;
use function str_repeat;
use function strlen;
use function substr_count;
use const JSON_THROW_ON_ERROR;

class LegacySkinAdapter implements SkinAdapter{

	private const DEFAULT_GEOMETRY_NAME = "geometry.humanoid.custom";
	private const SLIM_GEOMETRY_NAME_SUFFIX = "Slim";

	/**
	 * Since 1.26.40 the client refuses a skin whose geometry payload is an empty string. An empty JSON object is the
	 * way to say "this skin doesn't ship its own geometry".
	 */
	private const EMPTY_GEOMETRY_DATA = "{}";

	/**
	 * The client sends this for its own skins and expects to get it back. SkinData defaults to the current game
	 * version, which makes the client parse the geometry with the wrong engine and silently drop the skin.
	 */
	private const GEOMETRY_ENGINE_VERSION = "0.0.0";

	private const MAX_GEOMETRY_DATA_LENGTH = 256 * 1024;
	private const MAX_RESOURCE_PATCH_LENGTH = Limits::UINT16_MAX;

	public function toSkinData(Skin $skin) : SkinData{
		$capeData = $skin->getCapeData();
		$capeImage = $capeData === "" ? new SkinImage(0, 0, "") : new SkinImage(32, 64, $capeData);
		$geometryName = $skin->getGeometryName();
		if($geometryName === ""){
			$geometryName = self::DEFAULT_GEOMETRY_NAME;
		}
		$geometryData = $skin->getGeometryData();
		return new SkinData(
			$skin->getSkinId(),
			json_encode(["geometry" => ["default" => $geometryName]], JSON_THROW_ON_ERROR),
			SkinImage::fromLegacy($skin->getSkinData()), [],
			$capeImage,
			$geometryData === "" ? self::EMPTY_GEOMETRY_DATA : $geometryData,
			self::GEOMETRY_ENGINE_VERSION,
			armSize: str_ends_with($geometryName, self::SLIM_GEOMETRY_NAME_SUFFIX) ? SkinData::ARM_SIZE_SLIM : SkinData::ARM_SIZE_WIDE,
			trustedSkinFlag: SkinData::TRUSTED_SKIN_FLAG_TRUE
		);
	}

	public function fromSkinData(SkinData $data) : Skin{
		if($data->isPersona()){
			return new Skin("Standard_Custom", str_repeat(random_bytes(3) . "\xff", 4096));
		}

		$capeData = $data->isPersonaCapeOnClassic() ? "" : $data->getCapeImage()->getData();

		$resourcePatchData = $data->getResourcePatch();
		if(strlen($resourcePatchData) > self::MAX_RESOURCE_PATCH_LENGTH){
			throw new InvalidSkinException("Resource patch must be at most " . self::MAX_RESOURCE_PATCH_LENGTH . " bytes, but have " . strlen($resourcePatchData) . " bytes");
		}
		$resourcePatch = json_decode($resourcePatchData, true);
		if(is_array($resourcePatch) && isset($resourcePatch["geometry"]["default"]) && is_string($resourcePatch["geometry"]["default"])){
			$geometryName = $resourcePatch["geometry"]["default"];
		}else{
			throw new InvalidSkinException("Missing geometry name field");
		}

		$geometryData = $data->getGeometryData();
		$denseLength = strlen($geometryData) - substr_count($geometryData, " ") - substr_count($geometryData, "\n") - substr_count($geometryData, "\r") - substr_count($geometryData, "\t");
		if($denseLength > self::MAX_GEOMETRY_DATA_LENGTH * 2){
			throw new InvalidSkinException("Geometry data must be at most " . self::MAX_GEOMETRY_DATA_LENGTH . " bytes once minified, but have $denseLength bytes without whitespace");
		}

		$skin = new Skin($data->getSkinId(), $data->getSkinImage()->getData(), $capeData, $geometryName, $geometryData);
		$geometryLength = strlen($skin->getGeometryData());
		if($geometryLength > self::MAX_GEOMETRY_DATA_LENGTH){
			throw new InvalidSkinException("Geometry data must be at most " . self::MAX_GEOMETRY_DATA_LENGTH . " bytes once minified, but have $geometryLength bytes");
		}

		return $skin;
	}
}
