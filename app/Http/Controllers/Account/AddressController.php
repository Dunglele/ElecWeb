<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\VatProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $addresses = Address::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        $vatProfiles = VatProfile::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        return view('account.addresses', [
            'addresses' => $addresses,
            'vatProfiles' => $vatProfiles,
        ]);
    }

    public function storeAddress(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:80'],
            'recipient_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'min:8', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'province' => ['required', 'string', 'max:120'],
            'district' => ['required', 'string', 'max:120'],
            'ward' => ['required', 'string', 'max:120'],
            'street_address' => ['required', 'string', 'max:300'],
            'is_huit_pickup' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $makeDefault = $request->boolean('is_default')
            || ! Address::where('user_id', $user->id)->exists();

        DB::transaction(function () use ($user, $validated, $makeDefault, $request): void {
            if ($makeDefault) {
                Address::where('user_id', $user->id)->update(['is_default' => false]);
            }

            Address::create([
                'user_id' => $user->id,
                'label' => $validated['label'] ?? null,
                'recipient_name' => trim($validated['recipient_name']),
                'phone' => trim($validated['phone']),
                'email' => isset($validated['email']) ? trim((string) $validated['email']) : null,
                'province' => trim($validated['province']),
                'district' => trim($validated['district']),
                'ward' => trim($validated['ward']),
                'street_address' => trim($validated['street_address']),
                'is_huit_pickup' => $request->boolean('is_huit_pickup'),
                'is_default' => $makeDefault,
            ]);
        });

        return redirect('/account/addresses')->with('status', 'Đã lưu địa chỉ giao hàng mới.');
    }

    public function setDefaultAddress(Request $request, Address $address): RedirectResponse
    {
        if ((int) $address->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        DB::transaction(function () use ($request, $address): void {
            Address::where('user_id', $request->user()->id)->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return redirect('/account/addresses')->with('status', 'Đã cập nhật địa chỉ giao hàng mặc định.');
    }

    public function destroyAddress(Request $request, Address $address): RedirectResponse
    {
        if ((int) $address->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $address->delete();

        return redirect('/account/addresses')->with('status', 'Đã xóa địa chỉ giao hàng.');
    }

    public function storeVatProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'min:2', 'max:200'],
            'tax_code' => ['required', 'string', 'min:10', 'max:32'],
            'registered_address' => ['required', 'string', 'min:5', 'max:350'],
            'invoice_email' => ['required', 'email', 'max:190'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $makeDefault = $request->boolean('is_default')
            || ! VatProfile::where('user_id', $user->id)->exists();

        DB::transaction(function () use ($user, $validated, $makeDefault): void {
            if ($makeDefault) {
                VatProfile::where('user_id', $user->id)->update(['is_default' => false]);
            }

            VatProfile::create([
                'user_id' => $user->id,
                'company_name' => trim($validated['company_name']),
                'tax_code' => trim($validated['tax_code']),
                'registered_address' => trim($validated['registered_address']),
                'invoice_email' => trim($validated['invoice_email']),
                'is_default' => $makeDefault,
            ]);
        });

        return redirect('/account/addresses')->with('status', 'Đã lưu hồ sơ xuất hóa đơn VAT mới.');
    }

    public function setDefaultVatProfile(Request $request, VatProfile $vatProfile): RedirectResponse
    {
        if ((int) $vatProfile->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        DB::transaction(function () use ($request, $vatProfile): void {
            VatProfile::where('user_id', $request->user()->id)->update(['is_default' => false]);
            $vatProfile->update(['is_default' => true]);
        });

        return redirect('/account/addresses')->with('status', 'Đã cập nhật hồ sơ VAT mặc định.');
    }

    public function destroyVatProfile(Request $request, VatProfile $vatProfile): RedirectResponse
    {
        if ((int) $vatProfile->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $vatProfile->delete();

        return redirect('/account/addresses')->with('status', 'Đã xóa hồ sơ VAT.');
    }
}
