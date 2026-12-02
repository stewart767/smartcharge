import { router } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import StatusBadge from '../../../Components/StatusBadge';

interface StationRow {
    uuid: string;
    code: string;
    name: string;
    region: string;
    district: string | null;
    agent_name: string | null;
    station_category: string;
    operational_status: string;
    compliance_status: string;
    safety_status: string;
    ports_count: number;
    supports_battery_swap: boolean;
    can_approve: boolean;
    blocking_issues: string[];
}

interface StationsProps {
    stations: {
        data: StationRow[];
    };
}

export default function StationsIndex({ stations }: StationsProps) {
    const approveStation = (uuid: string) => {
        router.post(`/admin/stations/${uuid}/approve-compliance`);
    };

    return (
        <AdminLayout title="Charging Stations & Ports Registry">
            <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                    <div>
                        <h2 className="text-sm font-semibold text-navy-900">EWURA Station Registry</h2>
                        <p className="text-xs text-slate-500">
                            Unapproved public stations are blocked from accepting customer charging transactions.
                        </p>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full text-sm text-left">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-4 py-3">Station</th>
                                <th className="px-4 py-3">Operator / Agent</th>
                                <th className="px-4 py-3">Ports</th>
                                <th className="px-4 py-3">Compliance</th>
                                <th className="px-4 py-3">Safety</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {stations.data.map((st) => (
                                <tr key={st.uuid} className="hover:bg-slate-50">
                                    <td className="px-4 py-3">
                                        <div className="font-medium text-navy-900">{st.name}</div>
                                        <div className="text-xs text-slate-500">
                                            {st.code} · {st.region} {st.district ? `(${st.district})` : ''}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-slate-700">{st.agent_name ?? '—'}</td>
                                    <td className="px-4 py-3">{st.ports_count}</td>
                                    <td className="px-4 py-3">
                                        <StatusBadge status={st.compliance_status} />
                                        {st.blocking_issues.length > 0 && st.compliance_status !== 'approved' && (
                                            <div className="text-[11px] text-amber-700 mt-1">
                                                {st.blocking_issues[0]}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge status={st.safety_status} />
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {st.compliance_status !== 'approved' && (
                                            <button
                                                disabled={!st.can_approve}
                                                onClick={() => approveStation(st.uuid)}
                                                className={`px-3 py-1.5 rounded-lg text-xs font-medium ${
                                                    st.can_approve
                                                        ? 'bg-emerald-600 text-white hover:bg-emerald-700'
                                                        : 'bg-slate-100 text-slate-400 cursor-not-allowed'
                                                }`}
                                            >
                                                Approve EWURA
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AdminLayout>
    );
}
