<?php

namespace App\Http\Controllers;

use App\Services\ActuatorControl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KontrolAktuatorController extends Controller
{
    public function index(Request $request, ActuatorControl $control): View|RedirectResponse
    {
        abort_unless($this->isTeknisi(), 403);
        $context = $this->buildSharedContext($request);
        $device = $context['selectedModel'];
        if ($device === null) {
            return redirect()->route('perangkat.index');
        }

        return view('kontrol-aktuator', $context + [
            'controlsAvailable' => $control->canCommand($device),
            'commands' => $device->kontrolLogs()->where('trigger_sumber', 'manual')->latest('id')->paginate(8)->withQueryString()->fragment('pager-commands'),
        ]);
    }

    public function command(Request $request, ActuatorControl $control): JsonResponse|RedirectResponse
    {
        abort_unless($this->isTeknisi(), 403);
        $unit = $request->validate(['kode_unit' => ['required', 'string', 'max:32']])['kode_unit'];
        $device = $this->permittedJerigens()->where('kode_unit', $unit)->firstOrFail();
        abort_unless($control->canCommand($device), 409, 'Kontrol aktuator terkunci sampai commissioning selesai.');
        $mode = $request->routeIs('kontrol-aktuator.mode');
        $dosing = $request->routeIs('kontrol-aktuator.dosing');
        $values = $request->validate([
            'confirmed' => ['required', 'accepted'],
            'actuator' => [Rule::requiredIf(! $mode && ! $dosing), Rule::in(ActuatorControl::ACTUATORS)],
            'action' => ['required', Rule::in($mode ? ['auto', 'manual'] : ['off', 'pulse'])],
            'duration' => ['required_if:action,pulse', 'nullable', 'integer', 'min:1', 'max:900'],
        ]);
        $actuator = $mode ? 'mode' : ($dosing ? 'dosing_pump' : $values['actuator']);
        $duration = $values['action'] === 'pulse' ? (int) $values['duration'] : 0;
        abort_if(in_array($actuator, ['dosing_pump', 'solenoid_valve'], true) && $duration > 15, 422);

        $command = $control->request($device, $request->user(), $actuator, $values['action'], $duration);

        return $request->expectsJson()
            ? response()->json(['command_id' => $command->event_key, 'status' => $command->outcome], 202)
            : back()->with('pesan_sukses', 'Perintah dicatat dan menunggu konfirmasi perangkat.');
    }
}
