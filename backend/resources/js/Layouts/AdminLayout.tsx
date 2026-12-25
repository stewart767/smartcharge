import React, { useState } from 'react';
import { Link, usePage, router } from '@inertiajs/react';
import {
    LayoutDashboard,
    Users,
    UserCheck,
    Cpu,
    MapPin,
    FileCheck2,
    Wallet,
    ShieldCheck,
    LogOut,
    Menu,
    X,
} from 'lucide-react';

interface SharedProps {
    auth: {
        user: {
            uuid: string;
            name: string;
            email: string;
            user_type: string;
        } | null;
    };
    flash: {
        success?: string;
        error?: string;
    };
    [key: string]: unknown;
}

interface AdminLayoutProps {
    title: string;
    children: React.ReactNode;
}

const navItems = [
    { label: 'NOC Overview', href: '/admin/dashboard', icon: LayoutDashboard, active: true },
    { label: 'Stations & Ports', href: '/admin/stations', icon: MapPin, active: true },
    { label: 'EWURA Compliance', href: '/admin/compliance', icon: FileCheck2, active: true },
    { label: 'Agents', href: '/admin/agents', icon: UserCheck, active: true },
    { label: 'Customers', href: '/admin/customers', icon: Users, active: true },
    { label: 'Agent Boxes', href: '/admin/devices', icon: Cpu, active: true },
    { label: 'Financial Ledger', href: '/admin/finance', icon: Wallet, active: true },
    { label: 'Payments', href: '/admin/finance/payments', icon: Wallet, active: true },
];

export default function AdminLayout({ title, children }: AdminLayoutProps) {
    const { auth, flash } = usePage<SharedProps>().props;
    const [sidebarOpen, setSidebarOpen] = useState(false);

    const currentPath = typeof window !== 'undefined' ? window.location.pathname : '';

    const handleLogout = () => {
        router.post('/admin/logout');
    };

    return (
        <div className="min-h-screen bg-slate-50 flex">
            {/* Mobile backdrop */}
            {sidebarOpen && (
                <div
                    className="fixed inset-0 z-20 bg-navy-950/60 lg:hidden"
                    onClick={() => setSidebarOpen(false)}
                />
            )}

            {/* Sidebar */}
            <aside
                className={`fixed inset-y-0 left-0 z-30 w-64 bg-navy-900 text-white transform transition-transform duration-200 lg:static lg:translate-x-0 ${
                    sidebarOpen ? 'translate-x-0' : '-translate-x-full'
                } flex flex-col`}
            >
                <div className="h-16 px-6 flex items-center justify-between border-b border-navy-800">
                    <div className="flex items-center gap-2.5">
                        <div className="w-9 h-9 rounded-lg bg-white p-1 flex items-center justify-center shrink-0">
                            <img
                                src="/images/icon.png"
                                alt="YaoYao Smart Charge"
                                className="w-full h-full object-contain"
                            />
                        </div>
                        <div>
                            <div className="text-sm font-semibold tracking-tight">YaoYao Smart Charge</div>
                            <div className="text-[11px] text-slate-400">Admin Console</div>
                        </div>
                    </div>
                    <button
                        className="lg:hidden text-slate-400 hover:text-white"
                        onClick={() => setSidebarOpen(false)}
                    >
                        <X className="w-5 h-5" />
                    </button>
                </div>

                <nav className="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
                    {navItems.map((item) => {
                        const Icon = item.icon;
                        const isCurrent =
                            item.href !== '#' &&
                            (item.href === '/admin/finance'
                                ? currentPath === '/admin/finance'
                                : currentPath.startsWith(item.href));
                        if (!item.active) {
                            return (
                                <div
                                    key={item.label}
                                    className="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm text-slate-500 cursor-not-allowed"
                                >
                                    <span className="flex items-center gap-3">
                                        <Icon className="w-4 h-4" />
                                        {item.label}
                                    </span>
                                    <span className="text-[10px] uppercase tracking-wider bg-navy-800 px-1.5 py-0.5 rounded text-slate-400">
                                        Soon
                                    </span>
                                </div>
                            );
                        }

                        return (
                            <Link
                                key={item.label}
                                href={item.href}
                                className={`flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors ${
                                    isCurrent
                                        ? 'bg-smart-500/15 text-smart-500 border border-smart-500/20'
                                        : 'text-slate-300 hover:bg-navy-800 hover:text-white'
                                }`}
                            >
                                <Icon className="w-4 h-4" />
                                {item.label}
                            </Link>
                        );
                    })}
                </nav>

                <div className="p-4 border-t border-navy-800">
                    <div className="flex items-center gap-3 mb-3">
                        <div className="w-8 h-8 rounded-full bg-navy-700 flex items-center justify-center text-xs font-semibold text-smart-500">
                            <ShieldCheck className="w-4 h-4" />
                        </div>
                        <div className="min-w-0">
                            <div className="text-sm font-medium truncate">{auth.user?.name}</div>
                            <div className="text-xs text-slate-400 truncate">{auth.user?.email}</div>
                        </div>
                    </div>
                    <button
                        onClick={handleLogout}
                        className="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-xs font-medium bg-navy-800 hover:bg-navy-700 text-slate-200 transition-colors"
                    >
                        <LogOut className="w-3.5 h-3.5" />
                        Sign Out
                    </button>
                </div>
            </aside>

            {/* Main content */}
            <div className="flex-1 flex flex-col min-w-0">
                <header className="h-16 bg-white border-b border-slate-200 px-6 flex items-center justify-between">
                    <div className="flex items-center gap-3">
                        <button
                            className="lg:hidden text-slate-600 hover:text-slate-900"
                            onClick={() => setSidebarOpen(true)}
                        >
                            <Menu className="w-5 h-5" />
                        </button>
                        <h1 className="text-lg font-semibold text-navy-900">{title}</h1>
                    </div>
                    <div className="text-xs text-slate-500 hidden sm:block">
                        Timezone: Africa/Dar_es_Salaam (EAT) · Currency: TZS
                    </div>
                </header>

                <main className="flex-1 p-6 space-y-6 max-w-7xl w-full mx-auto">
                    {flash.success && (
                        <div className="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-lg text-sm">
                            {flash.success}
                        </div>
                    )}
                    {flash.error && (
                        <div className="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-lg text-sm">
                            {flash.error}
                        </div>
                    )}
                    {children}
                </main>
            </div>
        </div>
    );
}
