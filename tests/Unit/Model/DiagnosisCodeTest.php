<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\DiagnosisCode;
use PHPUnit\Framework\TestCase;

final class DiagnosisCodeTest extends TestCase
{
    private const MIGRATION = __DIR__ . '/../../../database/migrations/007_create_diagnosis_types.sql';

    public function testUnknownCodeIsRejected(): void
    {
        $this->assertNull(DiagnosisCode::tryFrom('nope'));
    }

    public function testDatabaseCodeMapsToItsCase(): void
    {
        $this->assertSame(DiagnosisCode::CrosshairOff, DiagnosisCode::from('crosshair_off'));
    }

    public function testCasesMatchTheCodesAllowedByTheMigrationCheck(): void
    {
        $this->assertSame(1, preg_match("/CHECK \\(code IN \\(([^)]*)\\)\\)/", $this->migration(), $match));
        preg_match_all("/'([a-z_]+)'/", $match[1], $codes);

        $this->assertSame($this->sorted($codes[1]), $this->sorted($this->caseValues()));
    }

    public function testCasesMatchTheCodesSeededByTheMigration(): void
    {
        preg_match_all("/^\\s*\\('([a-z_]+)',/m", $this->migration(), $codes);

        $this->assertSame($this->sorted($codes[1]), $this->sorted($this->caseValues()));
    }

    private function migration(): string
    {
        $sql = file_get_contents(self::MIGRATION);
        $this->assertIsString($sql);

        return $sql;
    }

    /** @return list<string> */
    private function caseValues(): array
    {
        return array_map(static fn (DiagnosisCode $code): string => $code->value, DiagnosisCode::cases());
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
