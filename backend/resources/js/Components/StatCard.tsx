interface StatCardProps {
    label: string;
    value: string | number;
    subtitle?: string;
    accent?: 'green' | 'navy' | 'amber';
}

export default function StatCard({ label, value, subtitle, accent = 'navy' }: StatCardProps) {
    const accentBar = {
        green: 'bg-smart-500',
        navy: 'bg-navy-800',
        amber: 'bg-amber-500',
    }[accent];

    return (
        <div className="bg-white rounded-xl border border-slate-200 p-5 shadow-xs relative overflow-hidden">
            <div className={`absolute top-0 left-0 right-0 h-1 ${accentBar}`} />
            <div className="text-xs font-medium uppercase tracking-wider text-slate-500">{label}</div>
            <div className="mt-2 text-2xl font-bold text-navy-900 tracking-tight">{value}</div>
            {subtitle && <div className="mt-1 text-xs text-slate-500">{subtitle}</div>}
        </div>
    );
}
