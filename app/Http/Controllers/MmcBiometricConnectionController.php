<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMmcBiometricConnectionRequest;
use App\Models\MmcBiometricConnection;
use App\Services\ZktecoConnection;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;

class MmcBiometricConnectionController extends Controller
{
    public function index(): View
    {
        $storageAvailable = Schema::hasTable('mmc_biometric_connections');
        $connection = $storageAvailable
            ? $this->savedTerminal()
            : null;

        return view('hr.biometric-connection.index', [
            'connection' => $connection,
            'storageAvailable' => $storageAvailable,
        ]);
    }

    public function update(UpdateMmcBiometricConnectionRequest $request): RedirectResponse
    {
        if (! Schema::hasTable('mmc_biometric_connections')) {
            return redirect()->route('hr.biometric.index')->with('error', 'Apply the biometric connection migration before saving device details.');
        }

        $connection = MmcBiometricConnection::query()->firstOrNew(['id' => 'MMC']);
        $details = $request->safe()->except('password');
        $details['tcp_port'] = (int) $details['tcp_port'];
        $connection->fill($details);
        if ($request->filled('password') || $connection->isDirty(['device_ip', 'tcp_port'])) {
            $connection->comm_key = $request->validated('password');
        }
        $connection->save();

        return redirect()->route('hr.biometric.index')->with('success', 'Biometric connection details saved.');
    }

    public function test(UpdateMmcBiometricConnectionRequest $request, ZktecoConnection $terminal): RedirectResponse
    {
        $details = $request->safe()->except('password');
        $key = $request->validated('password');
        if (blank($key) && Schema::hasTable('mmc_biometric_connections')) {
            $key = $this->savedTerminal()?->comm_key;
        }

        $result = $terminal->test($details['device_ip'], (int) $details['tcp_port'], $key);

        return redirect()->route('hr.biometric.index')
            ->withInput($details)
            ->with('connection_test', $result);
    }

    private function savedTerminal(): ?MmcBiometricConnection
    {
        return MmcBiometricConnection::query()->whereKey('MMC')
            ->where('device_ip', config('services.zkteco.ip'))
            ->where('tcp_port', config('services.zkteco.port'))
            ->first();
    }
}
