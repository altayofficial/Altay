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

namespace pocketmine\inventory\transaction;

use PHPUnit\Framework\TestCase;
use pocketmine\block\inventory\LoomInventory;
use pocketmine\block\utils\BannerPatternType;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\inventory\CraftItemEvent;
use pocketmine\event\player\PlayerLoomEvent;
use pocketmine\event\RegisteredListener;
use pocketmine\inventory\SimpleInventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Banner;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use pocketmine\timings\TimingsHandler;
use pocketmine\world\Position;

abstract class LoomTestPlayer extends Player{
	public function __destruct(){}
}

final class LoomTransactionTest extends TestCase{

	private LoomInventory $loom;
	private SimpleInventory $output;
	private LoomTransaction $transaction;
	private Banner $result;

	protected function setUp() : void{
		$this->loom = new LoomInventory(new Position(0, 0, 0, null));
		$this->loom->setItem(LoomInventory::SLOT_BANNER, VanillaItems::BANNER()->setCount(3));
		$this->loom->setItem(LoomInventory::SLOT_DYE, VanillaItems::DYE()->setCount(2));
		$this->loom->setItem(LoomInventory::SLOT_PATTERN, VanillaItems::FLOW_BANNER_PATTERN());
		$this->output = new SimpleInventory(2);
		$player = self::createStub(LoomTestPlayer::class);
		$player->method("getCurrentWindow")->willReturn($this->loom);
		$result = $this->loom->getResult(BannerPatternType::FLOW, 2);
		self::assertNotNull($result);
		$this->result = $result;
		$this->transaction = new LoomTransaction($player, $this->loom, BannerPatternType::FLOW, $result);
		foreach([LoomInventory::SLOT_BANNER, LoomInventory::SLOT_DYE] as $slot){
			$item = $this->loom->getItem($slot);
			$left = $item->getCount() - 2;
			$this->transaction->addAction(new SlotChangeAction($this->loom, $slot, $item, $left === 0 ? VanillaItems::AIR() : (clone $item)->setCount($left)));
		}
	}

	public function testLoomEventCanCancelWithoutConsumingItems() : void{
		$this->transaction->addAction(new SlotChangeAction($this->output, 0, VanillaItems::AIR(), $this->result));
		$plugin = self::createStub(Plugin::class);
		$handlers = HandlerListManager::global();
		$handlers->getListFor(CraftItemEvent::class)->register(new RegisteredListener(
			static function(CraftItemEvent $event) : void{
				self::fail("A loom must not fire CraftItemEvent");
			}, EventPriority::NORMAL, $plugin, false, new TimingsHandler("Craft")
		));
		$handlers->getListFor(PlayerLoomEvent::class)->register(new RegisteredListener(
			function(PlayerLoomEvent $event) : void{
				self::assertSame($this->transaction, $event->getTransaction());
				self::assertSame($this->transaction->getSource(), $event->getPlayer());
				self::assertSame($this->loom, $event->getInventory());
				self::assertSame(BannerPatternType::FLOW, $event->getPattern());
				self::assertTrue($this->result->equalsExact($event->getResult()));
				$event->cancel();
			}, EventPriority::NORMAL, $plugin, false, new TimingsHandler("Loom")
		));
		try{
			$this->transaction->execute();
			self::fail("Expected the loom transaction to be cancelled");
		}catch(TransactionCancelledException){
			self::assertSame(3, $this->loom->getItem(LoomInventory::SLOT_BANNER)->getCount());
			self::assertSame(2, $this->loom->getItem(LoomInventory::SLOT_DYE)->getCount());
			self::assertTrue($this->output->isSlotEmpty(0));
		}finally{
			$handlers->unregisterAll($plugin);
		}
	}

	public function testSplitOutputLeavesTemplateInLoom() : void{
		$single = (clone $this->result)->setCount(1);
		foreach([0, 1] as $slot){
			$this->transaction->addAction(new SlotChangeAction($this->output, $slot, VanillaItems::AIR(), $single));
		}
		$this->transaction->execute();
		self::assertTrue($this->output->contains($this->result));
		self::assertSame(1, $this->loom->getItem(LoomInventory::SLOT_BANNER)->getCount());
		self::assertTrue($this->loom->isSlotEmpty(LoomInventory::SLOT_DYE));
		self::assertTrue($this->loom->getItem(LoomInventory::SLOT_PATTERN)->equalsExact(VanillaItems::FLOW_BANNER_PATTERN()));
	}

	public function testRejectsChangedTemplate() : void{
		$this->transaction->addAction(new SlotChangeAction($this->output, 0, VanillaItems::AIR(), $this->result));
		$this->loom->setItem(LoomInventory::SLOT_PATTERN, VanillaItems::GUSTER_BANNER_PATTERN());
		$this->expectException(TransactionValidationException::class);
		$this->transaction->execute();
	}
}
