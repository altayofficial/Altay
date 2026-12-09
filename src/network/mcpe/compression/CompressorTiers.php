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

/**
 * One shared compressor per tier, all using the same algorithm. Sessions must share these instances rather than get
 * their own, since broadcasts and chunk caches are grouped by compressor object.
 */
final class CompressorTiers{
	public const FAST_LEVEL = 1;
	public const SMALL_LEVEL = 9;

	public function __construct(
		private Compressor $fast,
		private Compressor $balanced,
		private Compressor $small
	){
		if($fast->getNetworkId() !== $balanced->getNetworkId() || $small->getNetworkId() !== $balanced->getNetworkId()){
			throw new \InvalidArgumentException("All tiers must use the same compression algorithm");
		}
	}

	public function get(CompressionTier $tier) : Compressor{
		return match($tier){
			CompressionTier::FAST => $this->fast,
			CompressionTier::BALANCED => $this->balanced,
			CompressionTier::SMALL => $this->small,
		};
	}
}
