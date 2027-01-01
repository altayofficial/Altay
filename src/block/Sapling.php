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

use pocketmine\block\utils\SaplingType;
use pocketmine\block\utils\StaticSupportTrait;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\event\block\StructureGrowEvent;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\utils\Random;
use pocketmine\world\generator\object\LargeTree;
use pocketmine\world\generator\object\TreeFactory;
use function mt_rand;

class Sapling extends Flowable{
	use StaticSupportTrait;

	protected bool $ready = false;

	private SaplingType $saplingType;

	public function __construct(BlockIdentifier $idInfo, string $name, BlockTypeInfo $typeInfo, SaplingType $saplingType){
		parent::__construct($idInfo, $name, $typeInfo);
		$this->saplingType = $saplingType;
	}

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void{
		$w->bool($this->ready);
	}

	public function isReady() : bool{ return $this->ready; }

	/** @return $this */
	public function setReady(bool $ready) : self{
		$this->ready = $ready;
		return $this;
	}

	private function canBeSupportedAt(Block $block) : bool{
		$supportBlock = $block->getSide(Facing::DOWN);
		return $supportBlock->hasTypeTag(BlockTypeTags::DIRT) || $supportBlock->hasTypeTag(BlockTypeTags::MUD);
	}

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool{
		if($item instanceof Fertilizer && $this->grow($player)){
			$item->pop();

			return true;
		}

		return false;
	}

	public function ticksRandomly() : bool{
		return true;
	}

	public function onRandomTick() : void{
		$world = $this->position->getWorld();
		if($world->getFullLightAt($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ()) >= 8 && mt_rand(1, 7) === 1){
			if($this->ready){
				$this->grow(null);
			}else{
				$this->ready = true;
				$world->setBlock($this->position, $this);
			}
		}
	}

	private function findSquare() : ?Vector3{
		$world = $this->position->getWorld();
		$y = $this->position->getFloorY();
		foreach([0, -1] as $dx){
			$x = $this->position->getFloorX() + $dx;
			foreach([0, -1] as $dz){
				$z = $this->position->getFloorZ() + $dz;
				if($this->hasSameTypeId($world->getBlockAt($x, $y, $z)) &&
					$this->hasSameTypeId($world->getBlockAt($x + 1, $y, $z)) &&
					$this->hasSameTypeId($world->getBlockAt($x, $y, $z + 1)) &&
					$this->hasSameTypeId($world->getBlockAt($x + 1, $y, $z + 1))){
					return new Vector3($x, $y, $z);
				}
			}
		}
		return null;
	}

	private function grow(?Player $player) : bool{
		$world = $this->position->getWorld();
		$origin = match($this->saplingType){
			SaplingType::SPRUCE, SaplingType::JUNGLE, SaplingType::DARK_OAK, SaplingType::PALE_OAK => $this->findSquare(),
			default => null
		};
		if($origin === null){
			if($this->saplingType === SaplingType::DARK_OAK || $this->saplingType === SaplingType::PALE_OAK){
				return false;
			}
			$radius = match($this->saplingType){
				SaplingType::SPRUCE => 3,
				SaplingType::JUNGLE => 2,
				default => 0
			};
			if($radius > 0 && !LargeTree::isAreaLoaded($world, $this->position->getFloorX(), $this->position->getFloorZ(), $radius)){
				return false;
			}
		}
		$random = new Random(mt_rand());
		$type = $this->saplingType->getTreeType();
		$tree = $origin !== null ? new LargeTree($type, $random) : TreeFactory::get($random, $type);
		$origin ??= $this->position;
		$transaction = $tree?->getBlockTransaction($world, $origin->getFloorX(), $origin->getFloorY(), $origin->getFloorZ(), $random);
		if($transaction === null){
			return false;
		}

		$ev = new StructureGrowEvent($this, $transaction, $player);
		$ev->call();
		if($ev->isCancelled() || ($tree instanceof LargeTree && !$tree->hasBase($transaction, $origin))){
			return false;
		}
		if(!$transaction->apply()){
			return false;
		}
		if($tree instanceof LargeTree){
			$world->skipInitialLeafDecay($transaction);
		}
		return true;
	}

	public function getFuelTime() : int{
		return 100;
	}
}
