<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoShrinkTest extends TestCase
{
    use RefreshDatabase;

    /** Foto "de celular": grande e com ruído (não comprime fácil). */
    private function fotoGrande(): string
    {
        $img = imagecreatetruecolor(3000, 4000);
        for ($i = 0; $i < 60000; $i++) {
            imagesetpixel($img, random_int(0, 2999), random_int(0, 3999), random_int(0, 0xFFFFFF));
        }
        ob_start();
        imagejpeg($img, null, 95);

        return (string) ob_get_clean();
    }

    public function test_foto_do_produto_e_salva_reduzida(): void
    {
        Storage::fake('public');
        $family = Family::factory()->create();
        $this->actingAs($family->owner);

        $arquivo = UploadedFile::fake()->createWithContent('celular.jpg', $this->fotoGrande());

        $this->post('/despensa/produtos', [
            'name' => 'Café', 'location' => 'despensa', 'unit' => 'pct', 'quantity' => '1',
            'photo' => $arquivo,
        ])->assertSessionHasNoErrors();

        $p = Product::firstWhere('name', 'Café');
        $bytes = Storage::disk('public')->get($p->photo_path);
        [$largura, $altura] = getimagesizefromstring($bytes);
        $this->assertSame(1200, max($largura, $altura));
        $this->assertSame(900, $largura);
        $this->assertStringEndsWith('.jpg', $p->photo_path);
        $this->assertLessThan(strlen($this->fotoGrande()) / 3, strlen($bytes));
    }

    public function test_comando_reduz_fotos_antigas(): void
    {
        Storage::fake('public');
        $family = Family::factory()->create();
        $this->actingAs($family->owner);

        Storage::disk('public')->put('produtos/1/antiga.jpg', $this->fotoGrande());
        $p = Product::create([
            'name' => 'Leite', 'location' => 'geladeira', 'unit' => 'un', 'quantity' => 1,
            'photo_path' => 'produtos/1/antiga.jpg',
        ]);

        $this->artisan('fotos:reduzir')->assertSuccessful();

        $p->refresh();
        $this->assertNotSame('produtos/1/antiga.jpg', $p->photo_path);
        Storage::disk('public')->assertMissing('produtos/1/antiga.jpg');
        [$largura, $altura] = getimagesizefromstring(Storage::disk('public')->get($p->photo_path));
        $this->assertSame(1200, max($largura, $altura));
    }
}
