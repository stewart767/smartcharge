import React from 'react';
import { Head, useForm } from '@inertiajs/react';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/login');
    };

    return (
        <>
            <Head title="Admin Sign In" />
            <div className="min-h-screen bg-navy-950 flex items-center justify-center px-4">
                <div className="w-full max-w-md bg-white rounded-2xl shadow-xl border border-slate-200 p-8">
                    <div className="flex flex-col items-center text-center mb-6">
                        <img
                            src="/images/logo.png"
                            alt="YaoYao Smart Charge"
                            className="h-24 w-auto object-contain mb-3"
                        />
                        <h1 className="text-xl font-bold text-navy-900">YaoYao Smart Charge</h1>
                        <p className="text-xs text-slate-500">Enterprise Administration Console</p>
                    </div>

                    <form onSubmit={submit} className="space-y-4">
                        <div>
                            <label className="block text-sm font-medium text-slate-700 mb-1">
                                Administrator Email
                            </label>
                            <input
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                className="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-smart-500 focus:outline-none focus:ring-2 focus:ring-smart-500/20"
                                placeholder="admin@smartcharge.co.tz"
                                required
                            />
                            {errors.email && (
                                <p className="mt-1 text-xs text-rose-600">{errors.email}</p>
                            )}
                        </div>

                        <div>
                            <label className="block text-sm font-medium text-slate-700 mb-1">
                                Password
                            </label>
                            <input
                                type="password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                className="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-smart-500 focus:outline-none focus:ring-2 focus:ring-smart-500/20"
                                required
                            />
                            {errors.password && (
                                <p className="mt-1 text-xs text-rose-600">{errors.password}</p>
                            )}
                        </div>

                        <label className="flex items-center gap-2 text-sm text-slate-600">
                            <input
                                type="checkbox"
                                checked={data.remember}
                                onChange={(e) => setData('remember', e.target.checked)}
                                className="rounded border-slate-300 text-smart-600 focus:ring-smart-500"
                            />
                            Keep me signed in
                        </label>

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full bg-navy-900 hover:bg-navy-800 text-white font-medium py-2.5 rounded-lg text-sm transition-colors disabled:opacity-60"
                        >
                            {processing ? 'Signing in...' : 'Sign In'}
                        </button>
                    </form>
                </div>
            </div>
        </>
    );
}
