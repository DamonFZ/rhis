<?php

namespace Tests\Feature\Api\V1;

class SpineMappingApiTest extends Phase1ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_spine_mapping_requires_authentication(): void
    {
        $this->getJson('/api/v1/tools/spine-mapping')->assertUnauthorized();
    }

    public function test_spine_mapping_returns_complete_canonical_data(): void
    {
        $this->authenticatePad($this->createApiUser(), ['pad:imaging']);

        $expected = json_decode((string) file_get_contents(base_path('docs/SPINE_MAPPING_DATA.json')), true, 512, JSON_THROW_ON_ERROR);

        $response = $this->getJson('/api/v1/tools/spine-mapping')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.title', $expected['title'])
            ->assertJsonPath('data.disclaimer', $expected['disclaimer'])
            ->assertJsonCount(4, 'data.segments');

        $data = $response->json('data');
        $this->assertSame($expected, $data);

        $segments = collect($data['segments'])->keyBy('id');
        $this->assertSame(['cervical', 'upperThoracic', 'midLowerThoracic', 'lumbarSacral'], $segments->keys()->all());

        $this->assertCount(5, $segments['cervical']['organs']);
        $this->assertCount(3, $segments['upperThoracic']['organs']);
        $this->assertCount(4, $segments['midLowerThoracic']['organs']);
        $this->assertCount(4, $segments['lumbarSacral']['organs']);

        foreach ($segments as $segment) {
            $this->assertArrayHasKey('subtitle', $segment);
            $this->assertArrayHasKey('nerveType', $segment);
            $this->assertArrayHasKey('sysType', $segment);
            $this->assertArrayHasKey('icon', $segment);
            $this->assertNotEmpty($segment['logic']);
            $this->assertCount(4, $segment['symptoms']);
            foreach ($segment['organs'] as $organ) {
                $this->assertArrayHasKey('name', $organ);
                $this->assertArrayHasKey('icon', $organ);
            }
        }

        $this->assertSame('膈肌 (C3-C5)', $segments['cervical']['organs'][4]['name']);
        $this->assertStringContainsString('S2-S4', $segments['lumbarSacral']['logic']);
    }
}
