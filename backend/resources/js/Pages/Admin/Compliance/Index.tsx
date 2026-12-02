import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import StatCard from '../../../Components/StatCard';
import StatusBadge from '../../../Components/StatusBadge';
import { Download } from 'lucide-react';

interface ComplianceProps {
    summary: {
        total_stations: number;
        approved_stations: number;
        unapproved_stations: number;
        expired_documents: number;
        expiring_soon_documents: number;
        meter_calibration_warnings: number;
        unqualified_workforce_records: number;
        open_battery_safety_incidents: number;
        swap_stations_missing_recycling_contract: number;
    };
    documents: Array<{
        uuid: string;
        station_name: string | null;
        document_type: string;
        document_number: string | null;
        expiry_date: string | null;
        verification_status: string;
        is_expired: boolean;
    }>;
    meters: Array<{
        uuid: string;
        meter_serial: string;
        station_name: string | null;
        accuracy_class: string;
        calibration_expiry_date: string | null;
        status: string;
        is_expired: boolean;
    }>;
    incidents: Array<{
        uuid: string;
        reference: string;
        station_name: string | null;
        category: string;
        priority: string;
        status: string;
        created_at: string;
    }>;
    exports: Array<{
        uuid: string;
        report_type: string;
        format: string;
        submission_status: string;
        exported_by: string | null;
        exported_at: string;
    }>;
}

export default function ComplianceIndex({
    summary,
    documents,
    meters,
    incidents,
    exports: reportExports,
}: ComplianceProps) {
    const [reportType, setReportType] = useState('semi_annual_summary');
    const [format, setFormat] = useState('csv');

    const handleGenerate = (e: FormEvent) => {
        e.preventDefault();
        router.post('/admin/compliance/reports', { report_type: reportType, format });
    };

    return (
        <AdminLayout title="EWURA Regulatory Compliance & Reporting">
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard
                    label="Unapproved Stations"
                    value={String(summary.unapproved_stations)}
                    subtitle={`${summary.approved_stations} approved of ${summary.total_stations}`}
                    accent="amber"
                />
                <StatCard
                    label="Certificate Warnings"
                    value={`${summary.expired_documents} / ${summary.expiring_soon_documents}`}
                    subtitle="Expired / Expiring in 30d"
                    accent="amber"
                />
                <StatCard
                    label="Meter Calibration Warnings"
                    value={String(summary.meter_calibration_warnings)}
                    subtitle="EWURA ±1% accuracy tracking"
                    accent="navy"
                />
                <StatCard
                    label="Battery Safety & Recycling"
                    value={String(summary.open_battery_safety_incidents)}
                    subtitle={`${summary.swap_stations_missing_recycling_contract} swap stns missing recycling`}
                    accent="amber"
                />
            </div>

            {/* EWURA Report Generator */}
            <div className="bg-white rounded-xl border border-slate-200 p-5">
                <h2 className="text-sm font-semibold text-navy-900 mb-3">Generate EWURA Regulatory Report</h2>
                <form onSubmit={handleGenerate} className="flex flex-wrap items-end gap-3">
                    <div>
                        <label className="block text-xs font-medium text-slate-600 mb-1">Report Type</label>
                        <select
                            value={reportType}
                            onChange={(e) => setReportType(e.target.value)}
                            className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
                        >
                            <option value="semi_annual_summary">Semi-Annual Summary</option>
                            <option value="station_registration">Station Registration</option>
                            <option value="charging_energy">Charging Energy</option>
                            <option value="uptime">Charging Port Uptime</option>
                            <option value="tariffs">Tariffs</option>
                            <option value="battery_inventory">Battery Inventory</option>
                            <option value="battery_swaps">Battery Swaps</option>
                            <option value="battery_incidents">Battery Incidents</option>
                            <option value="meter_calibration">Meter Calibration</option>
                            <option value="customer_complaints">Customer Complaints</option>
                        </select>
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-slate-600 mb-1">Format</label>
                        <select
                            value={format}
                            onChange={(e) => setFormat(e.target.value)}
                            className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
                        >
                            <option value="csv">Excel / CSV (.csv)</option>
                            <option value="pdf_html">Printable PDF Report (.html)</option>
                            <option value="json">Structured JSON (.json)</option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        className="px-4 py-2 rounded-lg bg-navy-900 text-white text-sm font-medium hover:bg-navy-800"
                    >
                        Generate Export
                    </button>
                </form>

                {reportExports.length > 0 && (
                    <div className="mt-4 divide-y divide-slate-100">
                        {reportExports.map((exp) => (
                            <div key={exp.uuid} className="py-2 flex items-center justify-between text-xs">
                                <div>
                                    <span className="font-semibold text-navy-900">{exp.report_type}</span> ({exp.format}) ·{' '}
                                    <span className="text-slate-500">{exp.exported_at}</span>
                                </div>
                                <div className="flex items-center gap-3">
                                    <StatusBadge status={exp.submission_status} />
                                    <a
                                        href={`/admin/compliance/reports/${exp.uuid}/download`}
                                        className="inline-flex items-center gap-1 text-smart-600 font-medium hover:underline"
                                    >
                                        <Download className="w-3.5 h-3.5" /> Download
                                    </a>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Documents & Meters & Incidents */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div className="bg-white rounded-xl border border-slate-200 p-5">
                    <h2 className="text-sm font-semibold text-navy-900 mb-3">Station Compliance Certificates</h2>
                    <div className="divide-y divide-slate-100 text-xs">
                        {documents.length === 0 ? (
                            <p className="text-slate-500 py-3">No compliance documents uploaded yet.</p>
                        ) : (
                            documents.map((d) => (
                                <div key={d.uuid} className="py-2 flex items-center justify-between">
                                    <div>
                                        <div className="font-medium text-navy-900">{d.document_type}</div>
                                        <div className="text-slate-500">
                                            {d.station_name} · Exp: {d.expiry_date ?? 'N/A'}
                                        </div>
                                    </div>
                                    <StatusBadge status={d.is_expired ? 'expired' : d.verification_status} />
                                </div>
                            ))
                        )}
                    </div>
                </div>

                <div className="bg-white rounded-xl border border-slate-200 p-5">
                    <h2 className="text-sm font-semibold text-navy-900 mb-3">Meters (±1%) & Customer Incidents</h2>
                    <div className="divide-y divide-slate-100 text-xs">
                        {meters.map((m) => (
                            <div key={m.uuid} className="py-2 flex items-center justify-between">
                                <div>
                                    <div className="font-mono font-medium text-navy-900">{m.meter_serial}</div>
                                    <div className="text-slate-500">
                                        {m.station_name} · {m.accuracy_class} · Cal Exp: {m.calibration_expiry_date ?? 'N/A'}
                                    </div>
                                </div>
                                <StatusBadge status={m.is_expired ? 'expired' : m.status} />
                            </div>
                        ))}
                        {incidents.map((inc) => (
                            <div key={inc.uuid} className="py-2 flex items-center justify-between">
                                <div>
                                    <div className="font-medium text-navy-900">
                                        {inc.reference} · {inc.category}
                                    </div>
                                    <div className="text-slate-500">
                                        {inc.station_name ?? 'General'} · Priority: {inc.priority}
                                    </div>
                                </div>
                                <StatusBadge status={inc.status} />
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
