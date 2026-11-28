<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(): Response
    {
        $customers = Customer::with('user:id,name,phone,email,phone_verified_at')
            ->latest()
            ->paginate(15)
            ->through(fn (Customer $customer) => [
                'uuid' => $customer->uuid,
                'customer_code' => $customer->customer_code,
                'name' => $customer->user?->name,
                'phone' => $customer->user?->phone,
                'email' => $customer->user?->email,
                'phone_verified' => $customer->user?->phone_verified_at !== null,
                'status' => $customer->status,
                'created_at' => $customer->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Admin/Customers/Index', [
            'customers' => $customers,
        ]);
    }
}
