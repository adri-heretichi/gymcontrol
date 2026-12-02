<?php

namespace Tests\Feature;

use App\Livewire\AptosFisicos\CrearAptoFisico;
use App\Livewire\Socios\CrearSocio;
use App\Livewire\Socios\EditarSocio;
use App\Models\AptoFisico;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SeguridadDatosSociosArchivosTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\nCertificado ficticio de prueba\n%%EOF";

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['rol' => 'admin']);
    }

    private function socio(array $datos = []): Socio
    {
        return Socio::create(array_merge([
            'nombre' => 'Lucía', 'apellido' => 'Benítez', 'dni' => '28123456', 'sexo' => 'F',
            'token' => 'tok-'.uniqid(), 'estado' => 'activo', 'fecha_alta' => today(),
        ], $datos));
    }

    private function alta(array $datos)
    {
        $form = Livewire::actingAs($this->admin)->test(CrearSocio::class)
            ->set('nombre', 'Lucía')
            ->set('apellido', 'Benítez')
            ->set('dni', '28123456')
            ->set('sexo', 'F')
            ->set('fecha_alta', today()->toDateString());
        foreach ($datos as $campo => $valor) {
            $form->set($campo, $valor);
        }

        return $form->call('guardar');
    }

    public function test_dni_solo_numeros_entre_un_millon_y_99_millones(): void
    {
        foreach (['0000000', '999999', '100000000', '12.345.678', '1234567a', '01234567'] as $invalido) {
            $this->alta(['dni' => $invalido])->assertHasErrors(['dni' => 'regex']);
        }

        $this->alta(['dni' => '1000000'])->assertHasNoErrors(['dni']);
        $this->assertDatabaseHas('socios', ['dni' => '1000000']);
    }

    public function test_telefono_con_numeros_mas_espacios_y_guiones(): void
    {
        foreach (['1234567', '+54 (370) 4123456', 'llamar 3704112233', '+- - - - - -', str_repeat('1', 21)] as $invalido) {
            $this->alta(['celular' => $invalido])->assertHasErrors(['celular']);
        }

        $this->alta(['dni' => '29123456', 'celular' => '+54 370-4123456'])->assertHasNoErrors();
    }

    public function test_nombre_y_apellido_solo_letras_con_tildes_y_ene(): void
    {
        foreach (['Lu1sa', 'Ana_María', '<script>', 'José!!'] as $invalido) {
            $this->alta(['nombre' => $invalido])->assertHasErrors(['nombre' => 'regex']);
        }

        $this->alta(['nombre' => 'María  Ñuñez', 'apellido' => "D'Alessandro-Güemes", 'dni' => '30123456'])->assertHasNoErrors();
        $this->assertDatabaseHas('socios', ['nombre' => 'María Ñuñez', 'apellido' => "D'Alessandro-Güemes"]);
    }

    public function test_la_edicion_aplica_las_mismas_reglas(): void
    {
        $socio = $this->socio();

        Livewire::actingAs($this->admin)->test(EditarSocio::class, ['socio' => $socio])
            ->set('dni', '0000000')
            ->set('celular', 'sin teléfono')
            ->set('apellido', 'B3nítez')
            ->call('actualizar')
            ->assertHasErrors(['dni', 'celular', 'apellido']);
    }

    public function test_la_api_aplica_las_mismas_reglas(): void
    {
        $token = $this->admin->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson(route('api.socios.store'), [
            'nombre' => 'Lu1sa', 'apellido' => 'Pérez', 'dni' => '0000000', 'sexo' => 'F',
            'celular' => 'abc', 'membresia_id' => 999, 'fecha_alta' => today()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors(['nombre', 'dni', 'celular']);
    }

    public function test_un_certificado_con_extension_pdf_pero_contenido_distinto_se_rechaza(): void
    {
        Storage::fake('local');
        $socio = $this->socio();

        foreach ([
            UploadedFile::fake()->createWithContent('certificado.pdf', "MZ\x90\x00 ejecutable disfrazado"),
            UploadedFile::fake()->createWithContent('certificado.pdf', '<?php echo "hola";'),
            // Contenido PNG real pero con extensión .pdf.
            UploadedFile::fake()->createWithContent('certificado.pdf', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
        ] as $archivo) {
            Livewire::actingAs($this->admin)->test(CrearAptoFisico::class, ['socio' => $socio])
                ->set('fecha_emision', today()->toDateString())
                ->set('fecha_vencimiento', today()->addYear()->toDateString())
                ->set('archivo_cargado', $archivo)
                ->call('guardar')
                ->assertHasErrors('archivo_cargado');
        }

        $this->assertSame(0, AptoFisico::count());
    }

    public function test_un_certificado_valido_se_guarda_con_nombre_aleatorio(): void
    {
        Storage::fake('local');
        $socio = $this->socio();

        Livewire::actingAs($this->admin)->test(CrearAptoFisico::class, ['socio' => $socio])
            ->set('fecha_emision', today()->toDateString())
            ->set('fecha_vencimiento', today()->addYear()->toDateString())
            ->set('archivo_cargado', UploadedFile::fake()->createWithContent('Certificado Lucía Benítez DNI 28123456.pdf', self::PDF))
            ->call('guardar')
            ->assertHasNoErrors();

        $ruta = AptoFisico::query()->sole()->archivo;
        $this->assertMatchesRegularExpression('#^secure/aptos_fisicos/[A-Za-z0-9]{40}\.pdf$#', $ruta);
        $this->assertStringNotContainsString('28123456', $ruta);
        Storage::disk('local')->assertExists($ruta);
    }

    public function test_un_png_real_se_guarda_con_extension_png(): void
    {
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        Livewire::actingAs($this->admin)->test(CrearAptoFisico::class, ['socio' => $this->socio()])
            ->set('fecha_emision', today()->toDateString())
            ->set('fecha_vencimiento', today()->addYear()->toDateString())
            ->set('archivo_cargado', UploadedFile::fake()->createWithContent('foto.png', $png))
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertStringEndsWith('.png', AptoFisico::query()->sole()->archivo);
    }
}
