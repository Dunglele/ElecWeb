<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\VatProfile;
use App\Services\Address\VnAddressService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddressController extends Controller
{
    public function __construct(
        private readonly VnAddressService $vnAddressService,
    ) {}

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
            'vnTwoLevelEnabled' => $this->vnAddressService->isTwoLevelEnabled(),
            'vnDataset' => $this->vnAddressService->activeDataset(),
        ]);
    }

    public function storeAddress(Request $request): RedirectResponse
    {
        $twoLevelEnabled = $this->vnAddressService->isTwoLevelEnabled();
        $provinceCodeInput = trim((string) $request->input('province_code', ''));
        $wardCodeInput = trim((string) $request->input('ward_code', ''));
        $hasCodes = $provinceCodeInput !== '' || $wardCodeInput !== '';

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:80'],
            'recipient_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'min:8', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'province_code' => ['nullable', 'string', 'max:16'],
            'ward_code' => ['nullable', 'string', 'max:16'],
            'province' => [$hasCodes && $twoLevelEnabled ? 'nullable' : 'required', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'ward' => [$hasCodes && $twoLevelEnabled ? 'nullable' : 'required', 'string', 'max:120'],
            'street_address' => ['required', 'string', 'max:300'],
            'is_huit_pickup' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $addressPayload = [
            'province' => trim((string) ($validated['province'] ?? '')),
            'province_code' => null,
            'district' => isset($validated['district']) && trim((string) $validated['district']) !== ''
                ? trim((string) $validated['district'])
                : null,
            'ward' => trim((string) ($validated['ward'] ?? '')),
            'ward_code' => null,
            'address_dataset_version' => null,
            'address_model' => Address::MODEL_LEGACY,
        ];

        if ($hasCodes && $twoLevelEnabled) {
            $resolved = $this->vnAddressService->resolveValidPair($provinceCodeInput, $wardCodeInput);
            if ($resolved === null) {
                throw ValidationException::withMessages([
                    'ward_code' => 'Cặp Tỉnh/Thành phố và Xã/Phường/Đặc khu không hợp lệ hoặc không còn hiệu lực.',
                ]);
            }

            $addressPayload = [
                'province' => $resolved['province_name'],
                'province_code' => $resolved['province_code'],
                'district' => null,
                'ward' => $resolved['ward_name'],
                'ward_code' => $resolved['ward_code'],
                'address_dataset_version' => $resolved['dataset_version'],
                'address_model' => Address::MODEL_VN_2LEVEL,
            ];
        }

        $user = $request->user();
        $makeDefault = $request->boolean('is_default')
            || ! Address::where('user_id', $user->id)->exists();

        DB::transaction(function () use ($user, $validated, $addressPayload, $makeDefault, $request): void {
            if ($makeDefault) {
                Address::where('user_id', $user->id)->update(['is_default' => false]);
            }

            Address::create([
                'user_id' => $user->id,
                'label' => $validated['label'] ?? null,
                'recipient_name' => trim($validated['recipient_name']),
                'phone' => trim($validated['phone']),
                'email' => isset($validated['email']) ? trim((string) $validated['email']) : null,
                'province' => $addressPayload['province'],
                'province_code' => $addressPayload['province_code'],
                'district' => $addressPayload['district'],
                'ward' => $addressPayload['ward'],
                'ward_code' => $addressPayload['ward_code'],
                'address_dataset_version' => $addressPayload['address_dataset_version'],
                'address_model' => $addressPayload['address_model'],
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
        $twoLevelEnabled = $this->vnAddressService->isTwoLevelEnabled();
        $provinceCodeInput = trim((string) $request->input('province_code', ''));
        $wardCodeInput = trim((string) $request->input('ward_code', ''));
        $hasCodes = $provinceCodeInput !== '' || $wardCodeInput !== '';

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'min:2', 'max:200'],
            'tax_code' => ['required', 'string', 'min:10', 'max:32'],
            'registered_address' => ['required', 'string', 'min:5', 'max:350'],
            'province_code' => ['nullable', 'string', 'max:16'],
            'ward_code' => ['nullable', 'string', 'max:16'],
            'invoice_email' => ['required', 'email', 'max:190'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $vatAdminFields = [
            'province_code' => null,
            'ward_code' => null,
            'province_name' => null,
            'ward_name' => null,
            'address_dataset_version' => null,
        ];

        if ($hasCodes && $twoLevelEnabled) {
            $resolved = $this->vnAddressService->resolveValidPair($provinceCodeInput, $wardCodeInput);
            if ($resolved === null) {
                throw ValidationException::withMessages([
                    'ward_code' => 'Cặp Tỉnh/Thành phố và Xã/Phường/Đặc khu của hồ sơ VAT không hợp lệ hoặc không còn hiệu lực.',
                ]);
            }

            $vatAdminFields = [
                'province_code' => $resolved['province_code'],
                'ward_code' => $resolved['ward_code'],
                'province_name' => $resolved['province_name'],
                'ward_name' => $resolved['ward_name'],
                'address_dataset_version' => $resolved['dataset_version'],
            ];
        }

        $user = $request->user();
        $makeDefault = $request->boolean('is_default')
            || ! VatProfile::where('user_id', $user->id)->exists();

        DB::transaction(function () use ($user, $validated, $vatAdminFields, $makeDefault): void {
            if ($makeDefault) {
                VatProfile::where('user_id', $user->id)->update(['is_default' => false]);
            }

            VatProfile::create([
                'user_id' => $user->id,
                'company_name' => trim($validated['company_name']),
                'tax_code' => trim($validated['tax_code']),
                'registered_address' => trim($validated['registered_address']),
                'province_code' => $vatAdminFields['province_code'],
                'ward_code' => $vatAdminFields['ward_code'],
                'province_name' => $vatAdminFields['province_name'],
                'ward_name' => $vatAdminFields['ward_name'],
                'address_dataset_version' => $vatAdminFields['address_dataset_version'],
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
