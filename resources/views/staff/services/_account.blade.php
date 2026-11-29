{{--
  Account status and eligibility of a provider, kept apart (SVC-BR-35, SVC-BR-36):
  the account status lives on the account; eligibility for assignment needs an
  active account with an allowed role. Neither means an available appointment.
  The positive state only allows new links, so it is not labelled "eligible for
  assignment"; the negative label is the approved wording of SVC-AC-24.
--}}
@php
    $accountLabels = [
        'active' => ['الحساب مفعّل', 'ok'],
        'pending' => ['الحساب بانتظار الموافقة', 'wait'],
        'suspended' => ['الحساب موقوف', 'cx'],
    ];
    [$accountLabel, $accountPill] = $accountLabels[$profile->user->status->value];
@endphp
<span class="pill {{ $accountPill }} no-underline">{{ $accountLabel }}</span>
@if ($profile->isAssignable())
  <span class="pill role" title="حساب مفعّل ودور مسموح. لا يعني تحقق شروط الإسناد الفعلي ولا توفر موعد.">قابل للربط بخدمات</span>
@else
  <span class="pill wait" title="الحساب غير مفعّل أو دوره غير مسموح، فلا يُربط بخدمات جديدة.">غير مؤهل للإسناد</span>
@endif
