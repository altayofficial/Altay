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

namespace pocketmine\resourcepacks;

use Ahc\Json\Comment as CommentedJsonDecoder;
use pocketmine\network\mcpe\protocol\types\resourcepacks\DropdownPackSettingDefinition;
use pocketmine\network\mcpe\protocol\types\resourcepacks\LabelPackSettingDefinition;
use pocketmine\network\mcpe\protocol\types\resourcepacks\MultiSelectPackSettingDefinition;
use pocketmine\network\mcpe\protocol\types\resourcepacks\PackSettingDefinition;
use pocketmine\network\mcpe\protocol\types\resourcepacks\PackSettingDropdownOption;
use pocketmine\network\mcpe\protocol\types\resourcepacks\SliderPackSettingDefinition;
use pocketmine\network\mcpe\protocol\types\resourcepacks\TogglePackSettingDefinition;
use pocketmine\resourcepacks\json\Manifest;
use pocketmine\utils\Utils;
use Ramsey\Uuid\Uuid;
use function array_is_list;
use function assert;
use function count;
use function fclose;
use function feof;
use function file_exists;
use function filesize;
use function fopen;
use function fread;
use function fseek;
use function gettype;
use function hash_file;
use function implode;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function preg_match;
use function strlen;

class ZippedResourcePack implements ResourcePack{
	protected string $path;
	protected Manifest $manifest;
	protected ?string $sha256 = null;

	/**
	 * @var string[]
	 * @phpstan-var array<string, string>
	 */
	protected array $subpacks = [];

	/**
	 * @var PackSettingDefinition[]
	 * @phpstan-var list<PackSettingDefinition>
	 */
	protected array $settingDefinitions = [];

	/** @var resource */
	protected $fileResource;

	/**
	 * @param string $zipPath Path to the resource pack zip
	 * @throws ResourcePackException
	 */
	public function __construct(string $zipPath){
		$this->path = $zipPath;

		if(!file_exists($zipPath)){
			throw new ResourcePackException("File not found");
		}
		$size = filesize($zipPath);
		if($size === false){
			throw new ResourcePackException("Unable to determine size of file");
		}
		if($size === 0){
			throw new ResourcePackException("Empty file, probably corrupted");
		}

		$archive = new \ZipArchive();
		if(($openResult = $archive->open($zipPath)) !== true){
			throw new ResourcePackException("Encountered ZipArchive error code $openResult while trying to open $zipPath");
		}

		if(($manifestData = $archive->getFromName("manifest.json")) === false){
			$manifestPath = null;
			$manifestIdx = null;
			for($i = 0; $i < $archive->numFiles; ++$i){
				$name = Utils::assumeNotFalse($archive->getNameIndex($i), "This index should be valid");
				if(
					($manifestPath === null || strlen($name) < strlen($manifestPath)) &&
					preg_match('#.*/manifest.json$#', $name) === 1
				){
					$manifestPath = $name;
					$manifestIdx = $i;
				}
			}
			if($manifestIdx !== null){
				$manifestData = $archive->getFromIndex($manifestIdx);
				assert($manifestData !== false);
			}elseif($archive->locateName("pack_manifest.json") !== false){
				throw new ResourcePackException("Unsupported old pack format");
			}else{
				throw new ResourcePackException("manifest.json not found in the archive root");
			}
		}

		$archive->close();

		//maybe comments in the json, use stripped decoder (thanks mojang)
		try{
			$manifest = (new CommentedJsonDecoder())->decode($manifestData);
		}catch(\RuntimeException $e){
			throw new ResourcePackException("Failed to parse manifest.json: " . $e->getMessage(), 0, $e);
		}
		if(!($manifest instanceof \stdClass)){
			throw new ResourcePackException("manifest.json should contain a JSON object, not " . gettype($manifest));
		}

		$rawSettings = $manifest->settings ?? [];
		if(!is_array($rawSettings)){
			throw new ResourcePackException("Manifest \"settings\" should be a list");
		}

		$mapper = new \JsonMapper();
		$mapper->bExceptionOnMissingData = true;
		$mapper->bStrictObjectTypeChecking = true;

		try{
			/** @var Manifest $manifest */
			$manifest = $mapper->map($manifest, new Manifest());
		}catch(\JsonMapper_Exception $e){
			throw new ResourcePackException("Invalid manifest.json contents: " . $e->getMessage(), 0, $e);
		}
		if(!Uuid::isValid($manifest->header->uuid)){
			throw new ResourcePackException("Resource pack has an invalid UUID");
		}

		$this->manifest = $manifest;

		foreach($manifest->subpacks ?? [] as $subpack){
			$this->subpacks[$subpack->folder_name] = $subpack->name;
		}
		foreach(Utils::promoteKeys($rawSettings) as $index => $setting){
			if(!($setting instanceof \stdClass)){
				throw new ResourcePackException("Setting $index should be a JSON object");
			}
			$this->settingDefinitions[] = $this->parseSettingDefinition($setting, $index);
		}

		$this->fileResource = fopen($zipPath, "rb");
	}

	public function __destruct(){
		fclose($this->fileResource);
	}

	public function getPath() : string{
		return $this->path;
	}

	public function getPackName() : string{
		return $this->manifest->header->name;
	}

	public function getPackVersion() : string{
		return implode(".", $this->manifest->header->version);
	}

	public function getPackId() : string{
		return $this->manifest->header->uuid;
	}

	public function getPackDescription() : string{
		return $this->manifest->header->description ?? "";
	}

	/**
	 * @return string[]
	 * @phpstan-return array<string, string>
	 */
	public function getSubpacks() : array{
		return $this->subpacks;
	}

	/**
	 * @return PackSettingDefinition[]
	 * @phpstan-return list<PackSettingDefinition>
	 */
	public function getSettingDefinitions() : array{
		return $this->settingDefinitions;
	}

	public function getPackSize() : int{
		return filesize($this->path);
	}

	public function getSha256(bool $cached = true) : string{
		if($this->sha256 === null || !$cached){
			$this->sha256 = hash_file("sha256", $this->path, true);
		}
		return $this->sha256;
	}

	public function getPackChunk(int $start, int $length) : string{
		if($length < 1){
			throw new \InvalidArgumentException("Pack length must be positive");
		}
		fseek($this->fileResource, $start);
		if(feof($this->fileResource)){
			throw new \InvalidArgumentException("Requested a resource pack chunk with invalid start offset");
		}
		return Utils::assumeNotFalse(fread($this->fileResource, $length), "Already checked that we're not at EOF");
	}

	/**
	 * @throws ResourcePackException
	 */
	private function parseSettingDefinition(\stdClass $setting, int|string $index) : PackSettingDefinition{
		$type = $this->readSettingString($setting, "type", $index);
		if($type === "label"){
			return new LabelPackSettingDefinition($this->readSettingString($setting, "text", $index));
		}

		$name = $this->readSettingString($setting, "name", $index);
		if(preg_match('/^(?!minecraft:)[^:]+:.+$/', $name) !== 1){
			throw new ResourcePackException("Setting $index has an invalid name \"$name\", expected namespace:name");
		}
		$text = $this->readSettingString($setting, "text", $index);

		return match($type){
			"slider" => new SliderPackSettingDefinition(
				$name,
				$text,
				$this->readSettingFloat($setting, "min", $index),
				$this->readSettingFloat($setting, "max", $index),
				$this->readSettingFloat($setting, "step", $index),
				$this->readSettingFloat($setting, "default", $index)
			),
			"toggle" => new TogglePackSettingDefinition(
				$name,
				$text,
				$this->readSettingBool($setting, "default", $index)
			),
			"dropdown" => new DropdownPackSettingDefinition(
				$name,
				$text,
				$this->readSettingOptions($setting, $index),
				$this->readSettingString($setting, "default", $index)
			),
			"multiselect" => new MultiSelectPackSettingDefinition(
				$name,
				$text,
				$this->readSettingOptions($setting, $index),
				$this->readSettingStringList($setting, "defaults", $index),
				isset($setting->selection_text) ? $this->readSettingString($setting, "selection_text", $index) : ""
			),
			default => throw new ResourcePackException("Setting $index has an unknown type \"$type\"")
		};
	}

	/**
	 * @throws ResourcePackException
	 */
	private function readSettingString(\stdClass $setting, string $key, int|string $index) : string{
		$value = $setting->$key ?? null;
		if(!is_string($value)){
			throw new ResourcePackException("Setting $index is missing string field \"$key\"");
		}
		return $value;
	}

	/**
	 * @throws ResourcePackException
	 */
	private function readSettingFloat(\stdClass $setting, string $key, int|string $index) : float{
		$value = $setting->$key ?? null;
		if(!is_int($value) && !is_float($value)){
			throw new ResourcePackException("Setting $index is missing number field \"$key\"");
		}
		return (float) $value;
	}

	/**
	 * @throws ResourcePackException
	 */
	private function readSettingBool(\stdClass $setting, string $key, int|string $index) : bool{
		$value = $setting->$key ?? null;
		if(!is_bool($value)){
			throw new ResourcePackException("Setting $index is missing boolean field \"$key\"");
		}
		return $value;
	}

	/**
	 * @return string[]
	 * @phpstan-return list<string>
	 * @throws ResourcePackException
	 */
	private function readSettingStringList(\stdClass $setting, string $key, int|string $index) : array{
		$value = $setting->$key ?? null;
		if(!is_array($value) || !array_is_list($value)){
			throw new ResourcePackException("Setting $index is missing list field \"$key\"");
		}
		$result = [];
		foreach($value as $entry){
			if(!is_string($entry)){
				throw new ResourcePackException("Setting $index has a non-string entry in \"$key\"");
			}
			$result[] = $entry;
		}
		return $result;
	}

	/**
	 * @return PackSettingDropdownOption[]
	 * @phpstan-return list<PackSettingDropdownOption>
	 * @throws ResourcePackException
	 */
	private function readSettingOptions(\stdClass $setting, int|string $index) : array{
		$options = $setting->options ?? null;
		if(!is_array($options) || !array_is_list($options) || count($options) < 2 || count($options) > 20){
			throw new ResourcePackException("Setting $index must have between 2 and 20 options");
		}
		$result = [];
		foreach($options as $option){
			if(!($option instanceof \stdClass)){
				throw new ResourcePackException("Setting $index has an option that is not an object");
			}
			$result[] = new PackSettingDropdownOption(
				$this->readSettingString($option, "name", $index),
				$this->readSettingString($option, "text", $index)
			);
		}
		return $result;
	}
}
