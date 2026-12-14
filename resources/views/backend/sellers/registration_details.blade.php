@php
    $registrationDetails = [
        translate('Platform') => match ($shop->business_category) {
            'food' => 'Stufood',
            'product' => 'Stuqet',
            default => translate('Not specified'),
        },
        translate('Student Status') => match ($shop->student_status) {
            'student' => translate('Student'),
            'non_student' => translate('Non-student'),
            default => translate('Not specified'),
        },
        translate('School') => $shop->school?->name ?? translate('Not provided'),
        translate('School Email') => $shop->user->school_email ?: translate('Not provided'),
        translate('School Email Verification') => !$shop->user->school_email
            ? translate('Not applicable')
            : ($shop->user->school_email_verified_at ? translate('Verified') : translate('Unverified')),
        translate('Registration Status') => !isset($shop->registration_approval)
            ? translate('Not specified')
            : ($shop->registration_approval ? translate('Approved') : translate('Pending')),
    ];
@endphp
@foreach($registrationDetails as $label => $value)
    <div class="d-flex py-2 border-bottom-dashed2">
        <div class="w-210px fw-medium product-category-color">{{ $label }}</div>
        <div class="w-50 text-break">{{ $value }}</div>
    </div>
@endforeach
