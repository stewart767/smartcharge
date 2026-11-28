import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';

interface DeviceItem {
    uuid: string;
    serial_number: string;
    hardware_model: string;
    firmware_version: string | null;
    protocol_version: string;
    online_status: string;
    charging_status: string;
    last_communication_at: string | null;
    agent: { uuid: string; agent_code: string; business_name: string } | null;
    station: { name: string; region: string } | null;
}

interface ApprovedAgent {
    uuid: string;
    agent_code: string;
    business_name: string;
    region: string;
}

interface DevicesIndexProps {
    devices: { data: DeviceItem[] };
    approvedAgents: ApprovedAgent[];
    filters: { online_status: string };
    provisionedCredentials?: {
        device_key: string;
        device_secret: string;
        mqtt_client_id: string;
    } | null;
}

export default function DevicesIndex({
    devices,
    approvedAgents,
    filters,
    provisionedCredentials,
}: DevicesIndexProps) {
    const [showRegister, setShowRegister] = useState(false);
    const { data, setData, post, processing, reset, errors } = useForm({
        serial_number: '',
        hardware_model: 'SC-BOX-V1',
        firmware_version: '1.0.0',
        protocol_version: 'mqtt-v1',
    });

    const handleRegister = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/devices', {
            onSuccess: () => {
                reset();
                setShowRegister(false);
            },
        });
    };

    const handleAssign = (deviceUuid: string, agentUuid: string) => {
        if (!agentUuid) return;
        router.post(`/admin/devices/${deviceUuid}/assign`, { agent_uuid: agentUuid });
    };

    return (
        <AdminLayout title="Agent Box Fleet">
            <Head title="Agent Boxes" />

            {provisionedCredentials && (
                <div className="bg-navy-900 text-white rounded-xl p-5 border border-smart-500/40 space-y-2">
                    <div className="text-xs uppercase tracking-wider text-smart-500 font-semibold">
                        One-Time Device Credentials (Save Now — Not Shown Again)
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs font-mono">
                        <div className="bg-navy-800 p-2.5 rounded">
                            <span className="text-slate-400 block">Device Key</span>
                            {provisionedCredentials.device_key}
                        </div>
                        <div className="bg-navy-800 p-2.5 rounded">
                            <span className="text-slate-400 block">Device Secret</span>
                            {provisionedCredentials.device_secret}
                        </div>
                        <div className="bg-navy-800 p-2.5 rounded">
                            <span className="text-slate-400 block">MQTT Client ID</span>
                            {provisionedCredentials.mqtt_client_id}
                        </div>
                    </div>
                </div>
            )}

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2">
                    {['', 'online', 'offline', 'maintenance'].map((status) => (
                        <button
                            key={status || 'all'}
                            onClick={() => router.get('/admin/devices', { online_status: status }, { preserveState: true })}
                            className={`px-3 py-1.5 rounded-lg text-xs font-medium capitalize border transition-colors ${
                                filters.online_status === status
                                    ? 'bg-navy-900 text-white border-navy-900'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            {status || 'All Devices'}
                        </button>
                    ))}
                </div>
                <button
                    onClick={() => setShowRegister(!showRegister)}
                    className="px-4 py-2 rounded-lg bg-smart-600 hover:bg-smart-700 text-white text-xs font-medium"
                >
                    {showRegister ? 'Cancel' : '+ Register Agent Box'}
                </button>
            </div>

            {showRegister && (
                <form
                    onSubmit={handleRegister}
                    className="bg-white rounded-xl border border-slate-200 p-5 grid grid-cols-1 md:grid-cols-4 gap-4"
                >
                    <div>
                        <label className="block text-xs font-medium text-slate-700 mb-1">Serial Number</label>
                        <input
                            type="text"
                            value={data.serial_number}
                            onChange={(e) => setData('serial_number', e.target.value)}
                            placeholder="SC-TZ-0001"
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            required
                        />
                        {errors.serial_number && <p className="text-xs text-rose-600 mt-1">{errors.serial_number}</p>}
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-slate-700 mb-1">Hardware Model</label>
                        <input
                            type="text"
                            value={data.hardware_model}
                            onChange={(e) => setData('hardware_model', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-slate-700 mb-1">Protocol</label>
                        <input
                            type="text"
                            value={data.protocol_version}
                            onChange={(e) => setData('protocol_version', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div className="flex items-end">
                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full py-2 rounded-lg bg-navy-900 hover:bg-navy-800 text-white text-sm font-medium"
                        >
                            {processing ? 'Provisioning...' : 'Provision Device'}
                        </button>
                    </div>
                </form>
            )}

            <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-5 py-3 font-medium">Serial & Model</th>
                                <th className="px-5 py-3 font-medium">Assigned Agent</th>
                                <th className="px-5 py-3 font-medium">Connectivity</th>
                                <th className="px-5 py-3 font-medium">Charging</th>
                                <th className="px-5 py-3 font-medium">Last Seen</th>
                                <th className="px-5 py-3 font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {devices.data.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="px-5 py-10 text-center text-slate-400">
                                        No Agent Boxes registered yet.
                                    </td>
                                </tr>
                            ) : (
                                devices.data.map((device) => (
                                    <tr key={device.uuid} className="hover:bg-slate-50">
                                        <td className="px-5 py-4">
                                            <div className="font-semibold text-navy-900">{device.serial_number}</div>
                                            <div className="text-xs text-slate-500">
                                                {device.hardware_model} · {device.protocol_version}
                                            </div>
                                        </td>
                                        <td className="px-5 py-4">
                                            {device.agent ? (
                                                <div>
                                                    <div className="text-slate-800 font-medium">{device.agent.business_name}</div>
                                                    <div className="text-xs text-slate-500">{device.agent.agent_code}</div>
                                                </div>
                                            ) : (
                                                <select
                                                    defaultValue=""
                                                    onChange={(e) => handleAssign(device.uuid, e.target.value)}
                                                    className="rounded-md border border-slate-300 text-xs px-2 py-1"
                                                >
                                                    <option value="">Assign approved agent...</option>
                                                    {approvedAgents.map((a) => (
                                                        <option key={a.uuid} value={a.uuid}>
                                                            {a.business_name} ({a.region})
                                                        </option>
                                                    ))}
                                                </select>
                                            )}
                                        </td>
                                        <td className="px-5 py-4">
                                            <StatusBadge status={device.online_status === 'online' ? 'active' : 'inactive'} />
                                        </td>
                                        <td className="px-5 py-4">
                                            <span className="text-xs font-medium capitalize text-slate-700">
                                                {device.charging_status}
                                            </span>
                                        </td>
                                        <td className="px-5 py-4 text-xs text-slate-500">
                                            {device.last_communication_at ?? 'Never'}
                                        </td>
                                        <td className="px-5 py-4">
                                            <Link
                                                href={`/admin/devices/${device.uuid}`}
                                                className="text-xs font-medium text-smart-600 hover:text-smart-700"
                                            >
                                                Telemetry & Controls
                                            </Link>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AdminLayout>
    );
}
