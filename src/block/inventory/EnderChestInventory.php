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

namespace pocketmine\block\inventory;

use pocketmine\block\tile\EnderChest;
use pocketmine\inventory\DelegateInventory;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\PlayerEnderInventory;
use pocketmine\network\mcpe\protocol\BlockEventPacket;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\sound\EnderChestCloseSound;
use pocketmine\world\sound\EnderChestOpenSound;
use pocketmine\world\sound\Sound;

/**
 * EnderChestInventory is not a real inventory; it's just a gateway to the player's ender inventory.
 */
class EnderChestInventory extends DelegateInventory implements BlockInventory{
	use AnimatedBlockInventoryTrait {
		onClose as animatedBlockInventoryTrait_onClose;
	}

	/**
	 * The tile this window counts as a viewer of. It is the one found when the window was made and no other: the
	 * block may be broken and placed again, or its chunk unloaded and loaded again, while the window is open, and
	 * the tile then found at the same position has never counted this viewer.
	 *
	 * @phpstan-var \WeakReference<EnderChest>|null
	 */
	private ?\WeakReference $viewedTile;

	public function __construct(
		Position $holder,
		private PlayerEnderInventory $inventory,
		?EnderChest $viewedTile = null
	){
		parent::__construct($inventory);
		$this->holder = $holder;
		if($viewedTile === null && $holder->isValid()){
			$tile = $holder->getWorld()->getTile($holder);
			$viewedTile = $tile instanceof EnderChest ? $tile : null;
		}
		$this->viewedTile = $viewedTile !== null ? \WeakReference::create($viewedTile) : null;
	}

	public function getEnderInventory() : PlayerEnderInventory{
		return $this->inventory;
	}

	private function getViewedTile() : ?EnderChest{
		$tile = $this->viewedTile?->get();
		//a closed tile belongs to a block which is not there anymore
		return $tile !== null && !$tile->isClosed() ? $tile : null;
	}

	public function getViewerCount() : int{
		return $this->getViewedTile()?->getViewerCount() ?? 0;
	}

	protected function getOpenSound() : Sound{
		return new EnderChestOpenSound();
	}

	protected function getCloseSound() : Sound{
		return new EnderChestCloseSound();
	}

	protected function animateBlock(bool $isOpen) : void{
		$holder = $this->getHolder();

		//event ID is always 1 for a chest
		$holder->getWorld()->broadcastPacketToViewers($holder, BlockEventPacket::create(BlockPosition::fromVector3($holder), 1, $isOpen ? 1 : 0));
	}

	public function onClose(Player $who) : void{
		$this->animatedBlockInventoryTrait_onClose($who);
		$enderChest = $this->getViewedTile();
		//the count is only zero here if this window was made without raising it, and closing must never throw
		if($enderChest !== null && $enderChest->getViewerCount() > 0){
			$enderChest->setViewerCount($enderChest->getViewerCount() - 1);
		}
	}
}
