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
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\Dirt;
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
use function abs;
use function cos;
use function intdiv;
use function max;
use function sin;
use const M_PI;

final class LargeTree extends Tree{
	private const BASE = [[0, 0], [1, 0], [0, 1], [1, 1]];
	private const SIDES = [[1, 0, Facing::WEST], [0, 1, Facing::NORTH], [-1, 0, Facing::EAST], [0, -1, Facing::SOUTH]];

	public function __construct(private readonly TreeType $type, Random $random){
		[$log, $leaves, $base, $range] = match($type){
			TreeType::SPRUCE => [VanillaBlocks::SPRUCE_LOG(), VanillaBlocks::SPRUCE_LEAVES(), 13, 15],
			TreeType::JUNGLE => [VanillaBlocks::JUNGLE_LOG(), VanillaBlocks::JUNGLE_LEAVES(), 10, 20],
			TreeType::DARK_OAK => [VanillaBlocks::DARK_OAK_LOG(), VanillaBlocks::DARK_OAK_LEAVES(), 6, 2],
			TreeType::PALE_OAK => [VanillaBlocks::PALE_OAK_LOG(), VanillaBlocks::PALE_OAK_LEAVES(), 6, 2],
			default => throw new \InvalidArgumentException("Unsupported large tree type")
		};
		parent::__construct($log, $leaves, $base + $random->nextBoundedInt(3) + $random->nextBoundedInt($range));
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

	private function isOak() : bool{
		return $this->type === TreeType::DARK_OAK || $this->type === TreeType::PALE_OAK;
	}

	private static function isSoil(Block $block) : bool{
		return $block->hasTypeTag(BlockTypeTags::DIRT) || $block->hasTypeTag(BlockTypeTags::MUD);
	}

	protected function canOverride(Block $block) : bool{
		return $block instanceof Air || $block instanceof Leaves || $block->getTypeId() === BlockTypeIds::SNOW_LAYER;
	}

	public function canPlaceObject(ChunkManager $world, int $x, int $y, int $z, Random $random) : bool{
		$oak = $this->isOak();
		$radius = $oak ? 5 : 6;
		if(!$world->isInWorld($x - $radius, $y - 1, $z - $radius) ||
			!$world->isInWorld($x + $radius, $y + $this->treeHeight + 1, $z + $radius) ||
			($world instanceof World && !self::isAreaLoaded($world, $x, $z, $radius))){
			return false;
		}
		foreach(self::BASE as [$dx, $dz]){
			if(!$world->getBlockAt($x + $dx, $y, $z + $dz) instanceof Sapling ||
				!self::isSoil($world->getBlockAt($x + $dx, $y - 1, $z + $dz))){
				return false;
			}
		}
		for($dy = $oak ? 1 : 0; $dy <= $this->treeHeight + 1; ++$dy){
			$clearance = $dy === 0 || ($oak && $dy < $this->treeHeight - 1) ? 1 : 2;
			for($dx = -$clearance; $dx <= $clearance; ++$dx){
				for($dz = -$clearance; $dz <= $clearance; ++$dz){
					if($dy === 0 && $dx >= 0 && $dz >= 0){
						continue;
					}
					$block = $world->getBlockAt($x + $dx, $y + $dy, $z + $dz);
					if(!$this->canOverride($block) && !self::isSoil($block)){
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
		$top = $y + $this->treeHeight;
		$soil = $this->type === TreeType::SPRUCE ? VanillaBlocks::PODZOL() : VanillaBlocks::DIRT();
		foreach(self::BASE as [$dx, $dz]){
			$xx = $x + $dx;
			$zz = $z + $dz;
			if($this->type === TreeType::SPRUCE || !$world->getBlockAt($xx, $y - 1, $zz) instanceof Dirt){
				$tx->addBlockAt($xx, $y - 1, $zz, $soil);
			}
			$end = $this->isOak() || ($dx === 0 && $dz === 0) ? $top : $top - 1;
			for($yy = $y; $yy < $end; ++$yy){
				if($yy === $y || $this->canOverride($world->getBlockAt($xx, $yy, $zz))){
					$tx->addBlockAt($xx, $yy, $zz, $this->trunkBlock);
				}
			}
		}
		if($this->type === TreeType::SPRUCE){
			$this->spruce($tx, $x, $y, $z, $top, $random, $world->getMinY());
		}elseif($this->type === TreeType::JUNGLE){
			if(!$this->jungle($tx, $world, $x, $y, $z, $top, $random)){
				return null;
			}
			$this->vines($tx, $x, $y + 1, $z, $top - 2, $random, 1, 3);
		}else{
			$this->oak($tx, $x, $top, $z, $random);
			if($this->type === TreeType::DARK_OAK && $random->nextBoundedInt(6) === 0){
				$this->vines($tx, $x, $y, $z, $top, $random, 6, 7);
			}
		}
		return $tx;
	}

	private function leaf(BlockTransaction $tx, int $x, int $y, int $z) : void{
		$block = $tx->fetchBlockAt($x, $y, $z);
		if($block instanceof Air || $block->getTypeId() === BlockTypeIds::SNOW_LAYER){
			$tx->addBlockAt($x, $y, $z, $this->leafBlock);
		}
	}

	private function layer(BlockTransaction $tx, int $x, int $y, int $z, int $radius, int $width = 2) : void{
		for($dx = -$radius; $dx < $radius + $width; ++$dx){
			$rx = max(-$dx, $dx - $width + 1);
			for($dz = -$radius; $dz < $radius + $width; ++$dz){
				$rz = max(-$dz, $dz - $width + 1);
				if($rx * $rx + $rz * $rz <= $radius * $radius){
					$this->leaf($tx, $x + $dx, $y, $z + $dz);
				}
			}
		}
	}

	private function spruce(BlockTransaction $tx, int $x, int $y, int $z, int $top, Random $random, int $minY) : void{
		$depth = $random->nextRange(13, 17);
		$previous = -1;
		for($i = $depth; $i >= 0; --$i){
			$radius = intdiv(7 * $i, 2 * $depth);
			$extra = $i > 0 && $radius === $previous && (($top - $i) & 1) === 0;
			$previous = $radius;
			if($top - $i >= $y){
				$this->layer($tx, $x, $top - $i, $z, $radius + (int) $extra);
			}
		}

		$centres = [[-1, -1], [2, -1], [-1, 2], [2, 2]];
		for($i = 0; $i < 5; ++$i){
			$n = $random->nextBoundedInt(64);
			$dx = $n % 8;
			$dz = intdiv($n, 8);
			if($dx === 0 || $dx === 7 || $dz === 0 || $dz === 7){
				$centres[] = [$dx - 3, $dz - 3];
			}
		}
		$patch = [];
		foreach($centres as [$cx, $cz]){
			for($dx = -2; $dx <= 2; ++$dx){
				for($dz = -2; $dz <= 2; ++$dz){
					if(abs($dx) + abs($dz) < 4){
						$patch[$cx + $dx][$cz + $dz] = true;
					}
				}
			}
		}
		$podzol = VanillaBlocks::PODZOL();
		foreach($patch as $dx => $row){
			foreach($row as $dz => $_){
				for($yy = $y + 1; $yy >= max($minY, $y - 4); --$yy){
					$block = $tx->fetchBlockAt($x + $dx, $yy, $z + $dz);
					if(self::isSoil($block)){
						if(!$block->hasSameTypeId($podzol) && $block->getTypeId() !== BlockTypeIds::FARMLAND){
							$tx->addBlockAt($x + $dx, $yy, $z + $dz, $podzol);
						}
						break;
					}
					if($yy < $y - 1 && !$block instanceof Air){
						break;
					}
				}
			}
		}
	}

	private function jungle(BlockTransaction $tx, ChunkManager $world, int $x, int $y, int $z, int $top, Random $random) : bool{
		$lowest = $y + intdiv($this->treeHeight, 2);
		for($yy = $top - 2 - $random->nextBoundedInt(4); $yy > $lowest; $yy -= $random->nextRange(2, 5)){
			$angle = 2 * M_PI * $random->nextFloat();
			$dx = cos($angle);
			$dz = sin($angle);
			$bx = $x;
			$bz = $z;
			for($i = 0; $i < 5; ++$i){
				$bx = $x + (int) (1.5 + $i * $dx);
				$bz = $z + (int) (1.5 + $i * $dz);
				$by = $yy - 3 + intdiv($i, 2);
				$block = $tx->fetchBlockAt($bx, $by, $bz);
				if($this->canOverride($block)){
					$tx->addBlockAt($bx, $by, $bz, $this->trunkBlock);
				}elseif(!$block->hasSameTypeId($this->trunkBlock)){
					continue 2;
				}
			}
			$depth = $random->nextRange(2, 3);
			if($world instanceof World && !self::isAreaLoaded($world, $bx, $bz, $depth)){
				return false;
			}
			for($i = 0; $i < $depth; ++$i){
				$this->layer($tx, $bx, $yy - $i, $bz, $i + 1, 1);
			}
		}
		for($i = 0; $i < 3; ++$i){
			$this->layer($tx, $x, $top - $i, $z, $i + 3);
		}
		return true;
	}

	private function oak(BlockTransaction $tx, int $x, int $top, int $z, Random $random) : void{
		for($dx = -1; $dx <= 2; ++$dx){
			for($dz = -1; $dz <= 2; ++$dz){
				if(($dx >= 0 && $dx <= 1 && $dz >= 0 && $dz <= 1) || $random->nextBoundedInt(3) !== 0){
					continue;
				}
				$length = $random->nextRange(2, 4);
				for($i = 0; $i < $length; ++$i){
					$yy = $top - 2 - $i;
					if(!$this->canOverride($tx->fetchBlockAt($x + $dx, $yy, $z + $dz))){
						break;
					}
					$tx->addBlockAt($x + $dx, $yy, $z + $dz, $this->trunkBlock);
				}
				for($u = -2; $u <= 2; ++$u){
					for($v = -2; $v <= 2; ++$v){
						if(abs($u) + abs($v) < 4){
							$this->leaf($tx, $x + $dx + 1 + $u, $top - 2, $z + $dz + 1 + $v);
						}
						if(abs($u) <= 1 && abs($v) <= 1){
							$this->leaf($tx, $x + $dx + 1 + $u, $top - 1, $z + $dz + 1 + $v);
						}
					}
				}
			}
		}
		for($dx = -2; $dx <= 5; ++$dx){
			for($dz = -2; $dz <= 5; ++$dz){
				if(($dx >= -1 && $dx <= 3) || ($dz >= -1 && $dz <= 3)){
					$this->leaf($tx, $x + $dx, $top - 1, $z + $dz);
				}
				if($dx >= -1 && $dx <= 4 && $dz >= -1 && $dz <= 4){
					$this->leaf($tx, $x + $dx, $top - 2, $z + $dz);
				}
			}
		}
		$this->layer($tx, $x + 1, $top, $z + 1, 2);
		if($random->nextBoolean()){
			$this->layer($tx, $x + 1, $top + 1, $z + 1, 0);
		}
	}

	private function vines(BlockTransaction $tx, int $x, int $bottom, int $z, int $end, Random $random, int $chance, int $outOf) : void{
		foreach(self::SIDES as [$dx, $dz, $face]){
			$vine = VanillaBlocks::VINES()->setFace($face, true);
			for($i = 0; $i < 2; ++$i){
				$vx = $x + ($dx === 0 ? $i : ($dx > 0 ? 2 : -1));
				$vz = $z + ($dz === 0 ? $i : ($dz > 0 ? 2 : -1));
				for($yy = $bottom; $yy < $end; ++$yy){
					if($random->nextBoundedInt($outOf) >= $chance){
						continue;
					}
					$block = $tx->fetchBlockAt($vx, $yy, $vz);
					if(($block instanceof Air || ($this->isOak() && $block === $this->leafBlock)) &&
						$tx->fetchBlockAt($vx - $dx, $yy, $vz - $dz)->hasSameTypeId($this->trunkBlock)){
						$tx->addBlockAt($vx, $yy, $vz, $vine);
					}
				}
			}
		}
	}
}
