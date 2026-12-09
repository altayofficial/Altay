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

class CompressionTierSelectorTest extends TestCase{

	public function testStartsBalanced() : void{
		self::assertSame(CompressionTier::BALANCED, (new CompressionTierSelector())->getCurrent());
	}

	public function testSwitchesOnlyAfterEnoughSamples() : void{
		$selector = new CompressionTierSelector();
		for($i = 1; $i < CompressionTierSelector::SAMPLES_TO_SWITCH; ++$i){
			self::assertSame(CompressionTier::BALANCED, $selector->addSample(5));
		}
		self::assertSame(CompressionTier::FAST, $selector->addSample(5));
	}

	public function testSingleSpikeDoesNotSwitch() : void{
		$selector = new CompressionTierSelector(CompressionTier::FAST);
		for($i = 0; $i < 10; ++$i){
			$selector->addSample(10);
		}
		self::assertSame(CompressionTier::FAST, $selector->addSample(200));
		for($i = 0; $i < 10; ++$i){
			self::assertSame(CompressionTier::FAST, $selector->addSample(10));
		}
	}

	public function testSustainedHighPingMovesToSmall() : void{
		$selector = new CompressionTierSelector();
		for($i = 0; $i < 20; ++$i){
			$selector->addSample(300);
		}
		self::assertSame(CompressionTier::SMALL, $selector->getCurrent());
	}

	public function testInterruptedStreakStartsOver() : void{
		$selector = new CompressionTierSelector();
		$selector->addSample(5);
		$selector->addSample(5);
		$selector->addSample(200);
		$selector->addSample(5);
		self::assertSame(CompressionTier::BALANCED, $selector->getCurrent());
	}
}
