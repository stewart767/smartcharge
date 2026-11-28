import { Head } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';

interface CustomerItem {
    uuid: string;
    customer_code: string;
    name: string;
    phone: string;
    email: string | null;
    phone_verified: boolean;
    status: string;
    created_at: string;
}

export default function CustomersIndex({
    customers,
}: {
    customers: { data: CustomerItem[] };
}) {
    return (
        <AdminLayout title="Customer Directory">
            <Head title="Customers" />

            <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-5 py-3 font-medium">Customer</th>
                                <th className="px-5 py-3 font-medium">Phone</th>
                                <th className="px-5 py-3 font-medium">Verified</th>
                                <th className="px-5 py-3 font-medium">Status</th>
                                <th className="px-5 py-3 font-medium">Joined</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {customers.data.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="px-5 py-10 text-center text-slate-400">
                                        No customers registered yet.
                                    </td>
                                </tr>
                            ) : (
                                customers.data.map((customer) => (
                                    <tr key={customer.uuid} className="hover:bg-slate-50">
                                        <td className="px-5 py-4">
                                            <div className="font-semibold text-navy-900">{customer.name}</div>
                                            <div className="text-xs text-slate-500">{customer.customer_code}</div>
                                        </td>
                                        <td className="px-5 py-4 text-slate-700">{customer.phone}</td>
                                        <td className="px-5 py-4">
                                            <StatusBadge status={customer.phone_verified ? 'active' : 'pending'} />
                                        </td>
                                        <td className="px-5 py-4">
                                            <StatusBadge status={customer.status} />
                                        </td>
                                        <td className="px-5 py-4 text-xs text-slate-500">{customer.created_at}</td>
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
