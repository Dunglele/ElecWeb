@if (session('success'))
    <div role="status" class="rounded border p-3 bg-[#ECFDF5] text-[#157347]">{{ session('success') }}</div>
@endif
@if ($errors->any() || ! empty($warnings))
    <div role="alert" class="rounded border p-3 bg-[#FEF3C7] text-[#92400E]">
        <ul class="list-disc pl-5">
            @foreach (array_unique(array_merge($errors->all(), $warnings ?? [])) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
