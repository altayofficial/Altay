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

namespace pocketmine\block;

use PHPUnit\Framework\TestCase;
use pocketmine\event\block\StructureGrowEvent;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\RegisteredListener;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\plugin\Plugin;
use pocketmine\timings\TimingsHandler;
use pocketmine\world\format\Chunk;
use pocketmine\world\SimpleChunkManager;
use pocketmine\world\World;
use function range;

final class SaplingTest extends TestCase{
	private const CORNERS = [[7, 7], [7, 8], [8, 7], [8, 8]];

	private function plant(Sapling $sapling, bool $square = true) : World{
		$chunks = new SimpleChunkManager(0, 256);
		$chunks->setChunk(0, 0, new Chunk([], true));
		$world = self::createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$world->method("isChunkLoaded")->willReturnCallback(static fn(int $x, int $z) : bool => $chunks->getChunk($x, $z) !== null);
		$world->method("isInWorld")->willReturnCallback($chunks->isInWorld(...));
		$world->method("getBlockAt")->willReturnCallback($chunks->getBlockAt(...));
		$world->method("setBlockAt")->willReturnCallback($chunks->setBlockAt(...));

		foreach(self::CORNERS as [$x, $z]){
			$chunks->setBlockAt($x, 0, $z, VanillaBlocks::DIRT());
			if($square || ($x === 7 && $z === 7)){
				$chunks->setBlockAt($x, 1, $z, $sapling);
			}
		}
		return $world;
	}

	private function fertilize(World $world, int $x = 7, int $z = 7) : bool{
		$sapling = $world->getBlockAt($x, 1, $z);
		self::assertInstanceOf(Sapling::class, $sapling);
		$sapling->position($world, $x, 1, $z);
		$meal = VanillaItems::BONE_MEAL();
		$grew = $sapling->onInteract($meal, Facing::UP, new Vector3(0.5, 1, 0.5));
		self::assertSame($grew ? 0 : 1, $meal->getCount());
		return $grew;
	}

	public function testLargeTreeGrowsFromAnyCorner() : void{
		foreach([
			[VanillaBlocks::SPRUCE_SAPLING(), BlockTypeIds::SPRUCE_LOG],
			[VanillaBlocks::JUNGLE_SAPLING(), BlockTypeIds::JUNGLE_LOG],
			[VanillaBlocks::DARK_OAK_SAPLING(), BlockTypeIds::DARK_OAK_LOG],
			[VanillaBlocks::PALE_OAK_SAPLING(), BlockTypeIds::PALE_OAK_LOG]
		] as [$sapling, $log]){
			foreach(self::CORNERS as [$x, $z]){
				$world = $this->plant($sapling);
				$world->setBlockAt(8, 1, 8, (clone $sapling)->setReady(true));
				self::assertTrue($this->fertilize($world, $x, $z));
				foreach(self::CORNERS as [$tx, $tz]){
					self::assertSame($log, $world->getBlockAt($tx, 1, $tz)->getTypeId());
					self::assertSame($log, $world->getBlockAt($tx, 2, $tz)->getTypeId());
				}
			}
		}
	}

	public function testCanopyAboveLargeTreeTrunk() : void{
		foreach([
			[VanillaBlocks::SPRUCE_SAPLING(), BlockTypeIds::SPRUCE_LEAVES, 13, 29, range(7, 8)],
			[VanillaBlocks::JUNGLE_SAPLING(), BlockTypeIds::JUNGLE_LEAVES, 10, 31, range(4, 11)],
			[VanillaBlocks::DARK_OAK_SAPLING(), BlockTypeIds::DARK_OAK_LEAVES, 6, 9, range(6, 11)],
			[VanillaBlocks::PALE_OAK_SAPLING(), BlockTypeIds::PALE_OAK_LEAVES, 6, 9, range(6, 11)]
		] as [$sapling, $leaves, $minHeight, $maxHeight, $expected]){
			$world = $this->plant($sapling);
			self::assertTrue($this->fertilize($world));
			$height = 0;
			while($world->getBlockAt(7, $height + 1, 7) instanceof Wood){
				++$height;
			}
			self::assertGreaterThanOrEqual($minHeight, $height);
			self::assertLessThanOrEqual($maxHeight, $height);
			$row = [];
			for($x = 0; $x < Chunk::EDGE_LENGTH; ++$x){
				if($world->getBlockAt($x, $height + 1, 8)->getTypeId() === $leaves){
					$row[] = $x;
				}
			}
			self::assertSame($expected, $row);
		}
	}

	public function testMixedOrIncompleteSquareGrowsOnlyOneTree() : void{
		foreach([VanillaBlocks::AIR(), VanillaBlocks::BIRCH_SAPLING()] as $other){
			$sapling = VanillaBlocks::SPRUCE_SAPLING();
			$world = $this->plant($sapling);
			$world->setBlockAt(8, 1, 8, $other);
			self::assertTrue($this->fertilize($world));
			self::assertSame(BlockTypeIds::SPRUCE_LOG, $world->getBlockAt(7, 1, 7)->getTypeId());
			self::assertTrue($sapling->isSameState($world->getBlockAt(8, 1, 7)));
			self::assertTrue($sapling->isSameState($world->getBlockAt(7, 1, 8)));
			self::assertTrue($other->isSameState($world->getBlockAt(8, 1, 8)));
		}
	}

	public function testDarkAndPaleOakRequireFourSaplings() : void{
		foreach([VanillaBlocks::DARK_OAK_SAPLING(), VanillaBlocks::PALE_OAK_SAPLING()] as $sapling){
			$world = $this->plant($sapling, square: false);
			self::assertFalse($this->fertilize($world));
			self::assertTrue($sapling->isSameState($world->getBlockAt(7, 1, 7)));
		}
	}

	public function testBlockedTreeLeavesAllSaplingsInPlace() : void{
		$sapling = VanillaBlocks::JUNGLE_SAPLING();
		$world = $this->plant($sapling);
		$world->setBlockAt(8, 2, 8, VanillaBlocks::STONE());
		self::assertFalse($this->fertilize($world));
		self::assertSame(BlockTypeIds::STONE, $world->getBlockAt(8, 2, 8)->getTypeId());
		foreach(self::CORNERS as [$x, $z]){
			self::assertTrue($sapling->isSameState($world->getBlockAt($x, 1, $z)));
		}
	}

	public function testCancelledGrowthLeavesAllSaplingsInPlace() : void{
		$sapling = VanillaBlocks::SPRUCE_SAPLING();
		$world = $this->plant($sapling);
		$events = 0;
		$handlers = HandlerListManager::global()->getListFor(StructureGrowEvent::class);
		$listener = new RegisteredListener(
			static function(StructureGrowEvent $event) use (&$events) : void{
				++$events;
				$event->cancel();
			}, EventPriority::NORMAL, self::createStub(Plugin::class), false, new TimingsHandler("Growth")
		);
		$handlers->register($listener);
		try{
			self::assertFalse($this->fertilize($world));
			self::assertSame(1, $events);
			foreach(self::CORNERS as [$x, $z]){
				self::assertTrue($sapling->isSameState($world->getBlockAt($x, 1, $z)));
			}
		}finally{
			$handlers->unregister($listener);
		}
	}
}
