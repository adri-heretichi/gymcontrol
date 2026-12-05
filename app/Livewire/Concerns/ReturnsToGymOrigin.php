<?php

namespace App\Livewire\Concerns;

use App\Support\Volver;
use Livewire\Attributes\Locked;

trait ReturnsToGymOrigin
{
    #[Locked]
    public ?string $origenFormulario = null;

    public function mountReturnsToGymOrigin(): void
    {
        $this->origenFormulario = Volver::desdePeticion();
    }

    protected function volverDespuesDeGuardar(string $ruta, mixed $parametros = [])
    {
        if ($this->origenFormulario === null) {
            return redirect()->route($ruta, $parametros);
        }

        $confirmacion = session()->pull('message') ?? session()->pull('mensaje');
        if ($confirmacion !== null) {
            session()->flash('gym_confirmacion', $confirmacion);
        }

        return redirect()->to($this->origenFormulario);
    }
}
