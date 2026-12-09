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
 * Picks a compression tier from ping samples. The ping is smoothed and a new tier only sticks after it wins several
 * samples in a row, so a single lag spike does not flip the session around.
 */
final class CompressionTierSelector{
	public const BALANCED_PING_MS = 50;
	public const SMALL_PING_MS = 150;
	public const SMOOTHING = 0.3;
	public const SAMPLES_TO_SWITCH = 3;

	private ?float $smoothedPing = null;
	private CompressionTier $candidate;
	private int $candidateSamples = 0;

	public function __construct(
		private CompressionTier $current = CompressionTier::BALANCED
	){
		$this->candidate = $current;
	}

	public function getCurrent() : CompressionTier{
		return $this->current;
	}

	public function addSample(int $pingMs) : CompressionTier{
		$this->smoothedPing = $this->smoothedPing === null ?
			(float) $pingMs :
			$this->smoothedPing + self::SMOOTHING * ($pingMs - $this->smoothedPing);

		$wanted = match(true){
			$this->smoothedPing >= self::SMALL_PING_MS => CompressionTier::SMALL,
			$this->smoothedPing >= self::BALANCED_PING_MS => CompressionTier::BALANCED,
			default => CompressionTier::FAST
		};

		if($wanted === $this->current){
			$this->candidateSamples = 0;
		}elseif($wanted === $this->candidate){
			if(++$this->candidateSamples >= self::SAMPLES_TO_SWITCH){
				$this->current = $wanted;
				$this->candidateSamples = 0;
			}
		}else{
			$this->candidate = $wanted;
			$this->candidateSamples = 1;
		}

		return $this->current;
	}
}
