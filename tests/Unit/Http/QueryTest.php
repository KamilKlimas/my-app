<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\BadRequest;
use App\Http\Query;
use PHPUnit\Framework\TestCase;

final class QueryTest extends TestCase
{
    public function testStringReturnsGivenValue(): void
    {
        $query = new Query(['map' => 'de_mirage']);

        $this->assertSame('de_mirage', $query->string('map', 'all'));
    }

    public function testStringReturnsDefaultWhenParameterIsMissing(): void
    {
        $query = new Query([]);

        $this->assertSame('all', $query->string('map', 'all'));
    }

    public function testStringKeepsEmptyValueInsteadOfDefault(): void
    {
        $query = new Query(['map' => '']);

        $this->assertSame('', $query->string('map', 'all'));
    }

    public function testStringRejectsArrayValue(): void
    {
        $query = new Query(['map' => ['x']]);

        $this->expectException(BadRequest::class);
        $query->string('map', 'all');
    }

    public function testOptionalIntReturnsGivenDigitsAsInt(): void
    {
        $query = new Query(['duel' => '42']);

        $this->assertSame(42, $query->optionalInt('duel'));
    }

    public function testOptionalIntReturnsNullWhenParameterIsMissing(): void
    {
        $query = new Query([]);

        $this->assertNull($query->optionalInt('duel'));
    }

    public function testOptionalIntRejectsLetters(): void
    {
        $query = new Query(['duel' => 'abc']);

        $this->expectException(BadRequest::class);
        $query->optionalInt('duel');
    }

    public function testOptionalIntRejectsEmptyValue(): void
    {
        $query = new Query(['duel' => '']);

        $this->expectException(BadRequest::class);
        $query->optionalInt('duel');
    }

    public function testOptionalIntRejectsNegativeNumber(): void
    {
        $query = new Query(['duel' => '-1']);

        $this->expectException(BadRequest::class);
        $query->optionalInt('duel');
    }

    public function testOptionalIntRejectsNumberTooLongForInt(): void
    {
        $query = new Query(['duel' => '9999999999999999999']);

        $this->expectException(BadRequest::class);
        $query->optionalInt('duel');
    }

    public function testOptionalIntRejectsArrayValue(): void
    {
        $query = new Query(['duel' => ['1']]);

        $this->expectException(BadRequest::class);
        $query->optionalInt('duel');
    }
}
