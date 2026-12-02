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

namespace pocketmine\resourcepacks\json;

/**
 * Model for JsonMapper to represent resource pack manifest.json contents.
 */
final class Manifest{
	/** @required */
	public int $format_version;

	/** @required */
	public ManifestHeader $header;

	/**
	 * @var ManifestModuleEntry[]
	 * @required
	 */
	public array $modules;

	public ?ManifestMetadata $metadata = null;

	/** @var string[] */
	public ?array $capabilities = null;

	/** @var ManifestDependencyEntry[] */
	public ?array $dependencies = null;

	/** @var ManifestSubpackEntry[] */
	public ?array $subpacks = null;
}
