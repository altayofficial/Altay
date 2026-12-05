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

namespace pocketmine\network\mcpe\auth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\JwtUtils;
use function base64_encode;
use function openssl_pkey_get_private;
use function str_repeat;
use function strrpos;
use function substr;
use function time;

class AuthJwtHelperTest extends TestCase{

	// hmm, openssl_pkey_new() needs an openssl.cnf and the CI php binaries ship without one, so load a fixed throwaway key instead
	private const TEST_KEY = <<<PEM
-----BEGIN PRIVATE KEY-----
MIG2AgEAMBAGByqGSM49AgEGBSuBBAAiBIGeMIGbAgEBBDAXX9HRqC/HZSx6xEt+
Zcr8vyzJ4Ugc0y4+q7b05keeweoaww1DrdX1Afn6v1HerwmhZANiAATExut9zvNn
EA1qJAEll9acBXh7rtgqu+V73VJJh1XnHxYFeANhjGOGBKlkcPrpZXQJ4xZSefi+
ZPpRT4MvjoMwqs8JpmyqZQ1Koaz7wV4b4CoiThfUBRW2ciFkfQtp8V0=
-----END PRIVATE KEY-----
PEM;

	private static function signedToken(mixed $audience, \OpenSSLAsymmetricKey $key) : string{
		$claims = [
			"cpk" => "",
			"leguuid" => "",
			"xname" => "",
			"mid" => "",
			"ap" => 0,
			"nid" => "",
			"nname" => "",
			"pid" => "",
			"pname" => "",
			"xid" => "",
			"exp" => time() + 3600
		];
		if($audience !== null){
			$claims["aud"] = $audience;
		}
		return JwtUtils::create(["alg" => "ES384"], $claims, $key);
	}

	private static function loadKey() : \OpenSSLAsymmetricKey{
		$key = openssl_pkey_get_private(self::TEST_KEY);
		self::assertNotFalse($key);
		return $key;
	}

	/**
	 * @return \Generator<string, array{mixed}>
	 */
	public static function acceptedAudienceProvider() : \Generator{
		yield "string" => [AuthJwtHelper::MOJANG_AUDIENCE];
		yield "array" => [[AuthJwtHelper::MOJANG_AUDIENCE]];
		yield "array with others" => [["api://something-else", AuthJwtHelper::MOJANG_AUDIENCE]];
	}

	#[DataProvider("acceptedAudienceProvider")]
	public function testAcceptsAudience(mixed $audience) : void{
		$key = self::loadKey();
		$claims = AuthJwtHelper::validateSelfSignedAuthToken(self::signedToken($audience, $key), JwtUtils::emitDerPublicKey($key), AuthJwtHelper::MOJANG_AUDIENCE);
		self::assertSame($audience, $claims->aud);
	}

	/**
	 * @return \Generator<string, array{mixed}>
	 */
	public static function rejectedAudienceProvider() : \Generator{
		yield "missing" => [null];
		yield "wrong string" => ["api://something-else"];
		yield "array without match" => [["api://something-else"]];
		yield "empty array" => [[]];
		yield "number" => [1];
	}

	#[DataProvider("rejectedAudienceProvider")]
	public function testRejectsAudience(mixed $audience) : void{
		$key = self::loadKey();
		$this->expectException(VerifyLoginException::class);
		$this->expectExceptionMessage("Invalid JWT audience");
		AuthJwtHelper::validateSelfSignedAuthToken(self::signedToken($audience, $key), JwtUtils::emitDerPublicKey($key), AuthJwtHelper::MOJANG_AUDIENCE);
	}

	/**
	 * The client data is megabytes of skin, and all the worker needs from it is the key in its header. A payload
	 * which isn't even JSON shows it is left alone: only the signature is found wrong, as it was made for
	 * another payload.
	 */
	public function testClientDataPayloadIsNotDecoded() : void{
		$key = self::loadKey();
		$publicKeyDer = JwtUtils::emitDerPublicKey($key);
		[$header, , $signature] = JwtUtils::split(JwtUtils::create(["alg" => "ES384", "x5u" => base64_encode($publicKeyDer)], [], $key));

		$this->expectException(VerifyLoginException::class);
		$this->expectExceptionMessage("Invalid JWT signature");
		AuthJwtHelper::validateSelfSignedToken($header . "." . JwtUtils::b64UrlEncode("not json") . "." . $signature, $publicKeyDer);
	}

	public function testRejectsZeroSignature() : void{
		$key = self::loadKey();
		$token = self::signedToken(AuthJwtHelper::MOJANG_AUDIENCE, $key);
		$pos = strrpos($token, ".");
		self::assertNotFalse($pos);
		// 96 zero bytes, R and S both strip down to nothing
		$token = substr($token, 0, $pos + 1) . str_repeat("A", 128);

		$this->expectException(VerifyLoginException::class);
		$this->expectExceptionMessage("must not be zero");
		AuthJwtHelper::validateSelfSignedAuthToken($token, JwtUtils::emitDerPublicKey($key), AuthJwtHelper::MOJANG_AUDIENCE);
	}
}
