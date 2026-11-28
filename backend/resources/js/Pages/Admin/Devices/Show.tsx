import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';

interface DeviceShowProps {
    device: {
        uuid: string;
        serial_number: string;
        hardware_model: string;
        firmware_version: string | null;
        protocol_version: string;
        online_status: string;
        charging_status: string;
        qr_code_payload: string;
        agent: { business_name: string; agent_code: string } | null;
    };
    telemetry: Array<{
        id: number;
        voltage: string;
        current: string;
        power_kw: string;
        energy_kwh: string;
        temperature_c: string | null;
        charging_status: string;
        recorded_at: string;
    }>;
    events: Array<{
        uuid: string;
        event_type: string;
        severity: string;
        message: string;
        occurred_at: string;
    }>;
    commands: Array<{
        uuid: string;
        command_type: string;
        status: string;
        dispatched_at: string | null;
    }>;
}

export default function DeviceShow({ device, telemetry, events, commands }: DeviceShowProps) {
    const sendCommand = (commandType: string) => {
        router.post(`/admin/devices/${device.uuid}/commands`, { command_type: commandType });
    };

    return (
        <AdminLayout title={`Agent Box ${device.serial_number}`}>
            <Head title={device.serial_number} />

            <div className="bg-white rounded-xl border border-slate-200 p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <div className="flex items-center gap-3">
                        <h2 className="text-lg font-bold text-navy-900">{device.serial_number}</h2>
                        <StatusBadge status={device.online_status === 'online' ? 'active' : 'inactive'} />
                    </div>
                    <p className="text-xs text-slate-500 mt-1">
                        Model: {device.hardware_model} · Protocol: {device.protocol_version} · QR: {device.qr_code_payload}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {['status_request', 'lock', 'unlock', 'stop_charging'].map((cmd) => (
                        <button
                            key={cmd}
                            onClick={() => sendCommand(cmd)}
                            className="px-3 py-1.5 rounded-lg bg-navy-900 hover:bg-navy-800 text-white text-xs font-medium capitalize"
                        >
                            {cmd.replace('_', ' ')}
                        </button>
                    ))}
                </div>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div className="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <div className="px-5 py-4 border-b border-slate-200">
                        <h3 className="text-sm font-semibold text-navy-900">Recent Telemetry Readings</h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="bg-slate-50 uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Time</th>
                                    <th className="px-4 py-3">Voltage</th>
                                    <th className="px-4 py-3">Current</th>
                                    <th className="px-4 py-3">Power (kW)</th>
                                    <th className="px-4 py-3">Energy (kWh)</th>
                                    <th className="px-4 py-3">Temp</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {telemetry.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-8 text-center text-slate-400">
                                            No telemetry recorded yet.
                                        </td>
                                    </tr>
                                ) : (
                                    telemetry.map((row) => (
                                        <tr key={row.id}>
                                            <td className="px-4 py-3 text-slate-500">{row.recorded_at}</td>
                                            <td className="px-4 py-3">{row.voltage} V</td>
                                            <td className="px-4 py-3">{row.current} A</td>
                                            <td className="px-4 py-3 font-medium">{row.power_kw} kW</td>
                                            <td className="px-4 py-3 font-semibold text-smart-600">{row.energy_kwh} kWh</td>
                                            <td className="px-4 py-3">{row.temperature_c ? `${row.temperature_c} °C` : '-'}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="space-y-6">
                    <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-200">
                            <h3 className="text-sm font-semibold text-navy-900">Device Events</h3>
                        </div>
                        <div className="divide-y divide-slate-100 max-h-64 overflow-y-auto">
                            {events.map((ev) => (
                                <div key={ev.uuid} className="px-4 py-3">
                                    <div className="text-xs font-semibold text-navy-900">{ev.event_type}</div>
                                    <div className="text-xs text-slate-600">{ev.message}</div>
                                    <div className="text-[11px] text-slate-400 mt-0.5">{ev.occurred_at}</div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-200">
                            <h3 className="text-sm font-semibold text-navy-900">Command History</h3>
                        </div>
                        <div className="divide-y divide-slate-100">
                            {commands.length === 0 ? (
                                <div className="px-4 py-6 text-center text-xs text-slate-400">No commands dispatched.</div>
                            ) : (
                                commands.map((cmd) => (
                                    <div key={cmd.uuid} className="px-4 py-3 flex items-center justify-between text-xs">
                                        <span className="font-medium text-navy-900">{cmd.command_type}</span>
                                        <StatusBadge status={cmd.status} />
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
