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

namespace pocketmine\world\generator\object;

use pocketmine\block\Air;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\Leaves;
use pocketmine\block\Sapling;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\utils\Random;
use pocketmine\world\BlockTransaction;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\World;
use function intdiv;
use function max;
use function min;

final class LargeTree extends Tree{
	private const BASE = [[0, 0], [1, 0], [0, 1], [1, 1]];
	private const SIDES = [[1, 0, Facing::WEST], [0, 1, Facing::NORTH], [-1, 0, Facing::EAST], [0, -1, Facing::SOUTH]];

	public function __construct(private readonly TreeType $type, Random $random){
		[$log, $leaves, $height] = match($type){
			TreeType::SPRUCE => [VanillaBlocks::SPRUCE_LOG(), VanillaBlocks::SPRUCE_LEAVES(), $random->nextRange(15, 29) + $random->nextBoundedInt(3)],
			TreeType::JUNGLE => [VanillaBlocks::JUNGLE_LOG(), VanillaBlocks::JUNGLE_LEAVES(), $random->nextRange(12, 29) + $random->nextBoundedInt(3)],
			TreeType::DARK_OAK => [VanillaBlocks::DARK_OAK_LOG(), VanillaBlocks::DARK_OAK_LEAVES(), $random->nextRange(8, 11)],
			TreeType::PALE_OAK => [VanillaBlocks::PALE_OAK_LOG(), VanillaBlocks::PALE_OAK_LEAVES(), $random->nextRange(8, 11)],
			default => throw new \InvalidArgumentException("Unsupported large tree type")
		};
		parent::__construct($log, $leaves, $height);
	}

	public function hasBase(BlockTransaction $transaction, Vector3 $origin) : bool{
		foreach(self::BASE as [$dx, $dz]){
			if(!$this->trunkBlock->hasSameTypeId($transaction->fetchBlock($origin->add($dx, 0, $dz)))){
				return false;
			}
		}
		return true;
	}

	public static function isAreaLoaded(World $world, int $x, int $z, int $radius) : bool{
		$maxX = ($x + $radius) >> Chunk::COORD_BIT_SIZE;
		$maxZ = ($z + $radius) >> Chunk::COORD_BIT_SIZE;
		for($cx = ($x - $radius) >> Chunk::COORD_BIT_SIZE; $cx <= $maxX; ++$cx){
			for($cz = ($z - $radius) >> Chunk::COORD_BIT_SIZE; $cz <= $maxZ; ++$cz){
				if(!$world->isChunkLoaded($cx, $cz) || $world->isChunkLocked($cx, $cz)){
					return false;
				}
			}
		}
		return true;
	}

	public function canPlaceObject(ChunkManager $world, int $x, int $y, int $z, Random $random) : bool{
		$oak = $this->type === TreeType::DARK_OAK || $this->type === TreeType::PALE_OAK;
		$radius = $oak ? 4 : 6;
		if(!$world->isInWorld($x - $radius, $y - 1, $z - $radius) ||
			!$world->isInWorld($x + $radius + 1, $y + $this->treeHeight - 1, $z + $radius + 1)){
			return false;
		}
		if($world instanceof World && !self::isAreaLoaded($world, $x, $z, $radius + 1)){
			return false;
		}
		foreach(self::BASE as [$dx, $dz]){
			if(!$world->getBlockAt($x + $dx, $y, $z + $dz) instanceof Sapling){
				return false;
			}
			$soil = $world->getBlockAt($x + $dx, $y - 1, $z + $dz);
			if(!$soil->hasTypeTag(BlockTypeTags::DIRT) && !$soil->hasTypeTag(BlockTypeTags::MUD)){
				return false;
			}
		}
		for($dy = $oak ? 1 : 0; $dy < $this->treeHeight; ++$dy){
			$min = $dy === 0 ? -1 : -2;
			$max = $oak ? 3 : -$min;
			for($dx = $min; $dx <= $max; ++$dx){
				for($dz = $min; $dz <= $max; ++$dz){
					if($dy === 0 && $dx >= 0 && $dz >= 0){
						continue;
					}
					$block = $world->getBlockAt($x + $dx, $y + $dy, $z + $dz);
					if(!$block instanceof Air && !$block instanceof Leaves){
						return false;
					}
				}
			}
		}
		return true;
	}

	public function getBlockTransaction(ChunkManager $world, int $x, int $y, int $z, Random $random) : ?BlockTransaction{
		if(!$this->canPlaceObject($world, $x, $y, $z, $random)){
			return null;
		}
		$tx = new BlockTransaction($world);
		$top = $y + $this->treeHeight - 1;
		$soil = $this->type === TreeType::SPRUCE ? VanillaBlocks::PODZOL() : VanillaBlocks::DIRT();
		$oak = $this->type === TreeType::DARK_OAK || $this->type === TreeType::PALE_OAK;
		[$bendX, $bendZ] = $oak ? self::SIDES[$random->nextBoundedInt(4)] : [0, 0];
		foreach(self::BASE as [$dx, $dz]){
			$tx->addBlockAt($x + $dx, $y - 1, $z + $dz, $soil);
			for($yy = $y; $yy < $top; ++$yy){
				$bent = $yy >= $top - 3;
				$tx->addBlockAt($x + $dx + ($bent ? $bendX : 0), $yy, $z + $dz + ($bent ? $bendZ : 0), $this->trunkBlock);
			}
		}
		if($this->type === TreeType::SPRUCE){
			$this->spruce($tx, $x, $y, $z, $top, $random);
		}elseif($this->type === TreeType::JUNGLE){
			$this->jungle($tx, $x, $y, $z, $top, $random);
		}else{
			$this->oak($tx, $x + $bendX, $top, $z + $bendZ, $random);
		}
		return $tx;
	}

	private function layer(BlockTransaction $tx, int $x, int $y, int $z, int $radius, Random $random) : void{
		for($dx = -$radius; $dx <= $radius + 1; ++$dx){
			$rx = max(-$dx, $dx - 1);
			for($dz = -$radius; $dz <= $radius + 1; ++$dz){
				$rz = max(-$dz, $dz - 1);
				$distance = $rx * $rx + $rz * $rz;
				if($rx + $rz > 5 || $distance > $radius * ($radius + 1) || ($distance > $radius * $radius && $random->nextBoolean())){
					continue;
				}
				if($tx->fetchBlockAt($x + $dx, $y, $z + $dz) instanceof Air){
					$tx->addBlockAt($x + $dx, $y, $z + $dz, $this->leafBlock);
				}
			}
		}
	}

	private function spruce(BlockTransaction $tx, int $x, int $y, int $z, int $top, Random $random) : void{
		$depth = $random->nextBoolean() ? $random->nextRange(5, 8) : min($this->treeHeight - 3, $random->nextRange(12, 17));
		for($i = 0; $i <= $depth; ++$i){
			$radius = intdiv(3 * $i, $depth) + ($i % 2);
			$this->layer($tx, $x, $top - $i, $z, $radius, $random);
		}
		$podzol = VanillaBlocks::PODZOL();
		for($dx = -5; $dx <= 6; ++$dx){
			for($dz = -5; $dz <= 6; ++$dz){
				if(($dx - 0.5) ** 2 + ($dz - 0.5) ** 2 > $random->nextRange(9, 36)){
					continue;
				}
				$ground = $tx->fetchBlockAt($x + $dx, $y - 1, $z + $dz);
				if($ground->getTypeId() !== BlockTypeIds::FARMLAND &&
					($ground->hasTypeTag(BlockTypeTags::DIRT) || $ground->hasTypeTag(BlockTypeTags::MUD)) &&
					!$tx->fetchBlockAt($x + $dx, $y, $z + $dz)->isSolid()){
					$tx->addBlockAt($x + $dx, $y - 1, $z + $dz, $podzol);
				}
			}
		}
	}

	private function jungle(BlockTransaction $tx, int $x, int $y, int $z, int $top, Random $random) : void{
		$side = $random->nextBoundedInt(4);
		for($yy = $top - 5; $yy > $y + intdiv($this->treeHeight, 3); $yy -= $random->nextRange(5, 7)){
			[$dx, $dz] = self::SIDES[$side];
			$side = ($side + $random->nextRange(1, 3)) % 4;
			$bx = $x + ($dx > 0 ? 1 : 0);
			$bz = $z + ($dz > 0 ? 1 : 0);
			$by = $yy;
			$length = $random->nextRange(2, 4);
			for($step = 1; $step <= $length; ++$step){
				$ny = $yy + intdiv($step, 2);
				$block = $tx->fetchBlockAt($bx + $dx, $ny, $bz + $dz);
				if(!$block instanceof Air && !$block instanceof Leaves){
					break;
				}
				$bx += $dx;
				$bz += $dz;
				$by = $ny;
				$tx->addBlockAt($bx, $by, $bz, $this->trunkBlock);
			}
			$bx -= max($dx, 0);
			$bz -= max($dz, 0);
			$this->layer($tx, $bx, $by, $bz, 2, $random);
			$this->layer($tx, $bx, $by + 1, $bz, 1, $random);
		}
		foreach([2, 3, 4] as $i => $radius){
			$this->layer($tx, $x, $top - $i, $z, $radius, $random);
		}
		foreach(self::SIDES as [$dx, $dz, $face]){
			$vine = VanillaBlocks::VINES()->setFace($face, true);
			for($i = 0; $i < 2; ++$i){
				$vx = $x + ($dx === 0 ? $i : ($dx > 0 ? 2 : -1));
				$vz = $z + ($dz === 0 ? $i : ($dz > 0 ? 2 : -1));
				for($yy = $y + 1; $yy < $top - 2; ++$yy){
					if($random->nextBoundedInt(3) !== 0 && $tx->fetchBlockAt($vx, $yy, $vz) instanceof Air){
						$tx->addBlockAt($vx, $yy, $vz, $vine);
					}
				}
			}
		}
	}

	private function oak(BlockTransaction $tx, int $x, int $top, int $z, Random $random) : void{
		foreach(self::SIDES as [$dx, $dz]){
			if($random->nextBoundedInt(3) === 0){
				continue;
			}
			$bx = $x + ($dx > 0 ? 2 : $dx);
			$bz = $z + ($dz > 0 ? 2 : $dz);
			$length = $random->nextRange(2, 4);
			for($i = 2; $i <= $length; ++$i){
				$tx->addBlockAt($bx, $top - $i, $bz, $this->trunkBlock);
			}
			$this->layer($tx, $bx, $top - 3, $bz, 1, $random);
		}
		foreach([2, 3, 3] as $i => $radius){
			$this->layer($tx, $x, $top - $i, $z, $radius, $random);
		}
	}
}
