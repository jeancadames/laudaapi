<?php

namespace Tests\Unit\Landing;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase;
use Tests\Support\BusinessIdentityApplication;

final class PublicSolutionHttpTest extends TestCase
{
    public function createApplication()
    {
        $this->runtime = '/tmp/lauda-business-'.bin2hex(random_bytes(8));
        mkdir($this->runtime, 0700);
        file_put_contents($this->runtime.'/synthetic-only', 'Public catalog HTTP tests');

        $this->beforeApplicationDestroyed(BusinessIdentityApplication::restoreEnvironmentCallback());

        return BusinessIdentityApplication::create(dirname(__DIR__, 3), $this->runtime.'/central');
    }

    private string $runtime;

    protected function tearDown(): void
    {
        parent::tearDown();
        (new Filesystem)->deleteDirectory($this->runtime);
    }

    public function test_public_catalog_links_resolve_to_the_matching_solution_only(): void
    {
        $this->withoutVite();
        BusinessIdentityApplication::centralSchema();

        $source = file_get_contents(resource_path('js/lib/publicSolutions.ts'));
        [, $main] = explode('export const solutions:', $source, 2);
        [$main, $onRequest] = explode('export const sectorSolutions:', $main, 2);
        preg_match_all("/\bkey: '([a-z0-9-]+)'/", $main, $mainKeys);
        preg_match_all("/\bid: '([a-z0-9-]+)'/", $onRequest, $onRequestKeys);

        $published = array_fill_keys($mainKeys[1], 'main') + array_fill_keys($onRequestKeys[1], 'on_request');
        $this->assertNotEmpty($published);
        $this->assertSame($published, config('public_solutions'));

        $headers = ['X-Inertia' => 'true'];
        $this->get('/servicios', $headers)->assertOk()->assertJsonPath('component', 'Marketplace/Index')
            ->assertJsonMissingPath('props.selectedSolution');
        foreach ($published as $key => $visibility) {
            $this->get('/servicios/'.$key, $headers)->assertOk()->assertJsonPath('component', 'Marketplace/Index')
                ->assertJsonPath('props.selectedSolution', ['key' => $key, 'visibility' => $visibility])
                ->assertJsonMissingPath('props.catalog');
        }

        foreach (['erp-crm', 'no-publicada', 'POS', 'pos/otra'] as $key) {
            $this->get('/servicios/'.$key)->assertNotFound();
        }
    }
}
