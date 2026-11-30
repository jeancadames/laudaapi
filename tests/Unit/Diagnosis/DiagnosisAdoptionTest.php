<?php

namespace Tests\Unit\Diagnosis;

use App\Services\Diagnosis\DiagnosisAdoption;
use App\Services\Diagnosis\DiagnosisPdf;
use PHPUnit\Framework\TestCase;

final class DiagnosisAdoptionTest extends TestCase
{
    public function test_recommendations_respect_declared_needs_availability_readiness_and_preferences(): void
    {
        $service = new DiagnosisAdoption;
        $product = ['name' => 'Caja', 'availability' => 'Publicado', 'includes' => [], 'inclusion_codes' => []];
        $row = ['area' => 'sales', 'state' => 'manual', 'intent' => 'explore', 'goal' => 'Vender'];
        $input = ['systems' => [$row], 'goals' => ['Vender']];
        $run = fn ($changes = [], $catalog = ['pos' => true], $capacity = 80, $urgency = 75) => $service->recommendations(
            array_replace($input, ['systems' => [array_replace($row, $changes)]]), array_map(fn () => $product, $catalog), $urgency, $capacity);
        self::assertSame('Prioritaria', $run()[0]['priority']);
        self::assertSame('Futura', $run(capacity: 20)[0]['priority']);
        self::assertSame('Recomendada', $run(urgency: 30)[0]['priority']);
        foreach ([['state' => 'na'], ['intent' => 'keep'], ['state' => 'covered'], ['area' => 'bi'], ['goal' => 'Otro'], ['area' => 'shop']] as $changes) {
            self::assertSame([], $run($changes));
        }
        self::assertSame([], $run(catalog: []));
        self::assertStringContainsString('migrar', $run(['state' => 'covered', 'intent' => 'replace'])[0]['prerequisite']);
        self::assertStringContainsString('compatibilidad', $run(['intent' => 'integrate'])[0]['prerequisite']);
        $input['systems'][] = array_replace($row, ['area' => 'inventory']);
        $matches = $service->recommendations($input, ['pos' => $product], 75, 80);
        self::assertCount(2, $matches);
    }

    public function test_pdf_paginates_escapes_text_and_indexes_each_object(): void
    {
        $pdf = (new DiagnosisPdf)->render('Diagnóstico', array_fill(0, 100, 'Empresa (QA) · año'));
        self::assertStringContainsString('/Count 3', $pdf);
        self::assertStringContainsString('Empresa \\(QA\\)', $pdf);
        preg_match('/startxref\n(\d+)/', $pdf, $match);
        self::assertSame('xref', substr($pdf, (int) $match[1], 4));
        preg_match_all('/^(\d{10}) 00000 n /m', $pdf, $indexes);
        foreach ($indexes[1] as $i => $offset) {
            self::assertStringStartsWith(($i + 1).' 0 obj',substr($pdf,(int) $offset));
        }
    }
}
