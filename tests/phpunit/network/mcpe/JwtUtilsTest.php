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

namespace pocketmine\network\mcpe;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function json_encode;
use function str_repeat;
use const JSON_THROW_ON_ERROR;

final class JwtUtilsTest extends TestCase{

	/**
	 * @param mixed[] $header
	 */
	private static function token(array $header, string $payload) : string{
		return JwtUtils::b64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR)) . "." . JwtUtils::b64UrlEncode($payload) . "." . JwtUtils::b64UrlEncode("signature");
	}

	public function testParseHeaderLeavesThePayloadAlone() : void{
		$header = ["alg" => "ES384", "x5u" => "key"];

		//parse() would refuse this payload, so getting the header back shows it was never decoded
		self::assertSame($header, JwtUtils::parseHeader(self::token($header, "not json")));
	}

	/**
	 * @return \Generator<string, array{\Closure(string) : mixed}>
	 */
	public static function headerDecoderProvider() : \Generator{
		yield "parse" => [static fn(string $token) : mixed => JwtUtils::parse($token)];
		yield "parseHeader" => [static fn(string $token) : mixed => JwtUtils::parseHeader($token)];
	}

	/**
	 * A header is decoded for tokens whose signature has not been checked yet, by workers with little memory.
	 *
	 * @phpstan-param \Closure(string) : mixed $decode
	 */
	#[DataProvider("headerDecoderProvider")]
	public function testOversizedHeaderIsRejected(\Closure $decode) : void{
		$token = self::token(["alg" => "ES384", "x5u" => str_repeat("A", 8192)], "{}");

		$this->expectException(JwtException::class);
		$this->expectExceptionMessage("JWT header must be at most");
		$decode($token);
	}

	/**
	 * @phpstan-param \Closure(string) : mixed $decode
	 */
	#[DataProvider("headerDecoderProvider")]
	public function testHeaderOfARealSizeIsAccepted(\Closure $decode) : void{
		//the header of a client token holds a P-384 public key, about 160 characters of base64
		$token = self::token(["alg" => "ES384", "x5u" => str_repeat("A", 160)], "{}");

		$decode($token);
		$this->addToAssertionCount(1);
	}
}
