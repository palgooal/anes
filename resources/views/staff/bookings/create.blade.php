{{-- A booking the administrator enters for a beneficiary (MB-D1 to D7): same gate, slots and checks as the website. --}}
<x-staff-layout title="حجز جديد" subtitle="حجز يُدخله المدير نيابةً عن المستفيد" active="bk">
  @include('staff.bookings._nav', ['current' => 'create', 'demo' => $gate['open'] && $gate['mode'] === 'demo'])

  @if (! $gate['open'])
    <p class="note" role="status"><b>الحجز غير متاح حاليًا.</b> الحجز الإداري يخضع لبوابة الحجز نفسها، وهي مغلقة. التفاصيل في <a href="{{ route('staff.bookings.readiness') }}">جاهزية الحجز</a>.</p>
  @else
    @if ($gate['mode'] === 'demo')
      <p class="note">في التشغيل التجريبي لا يُقبل إلا رقم جوال مصرح به للعرض.</p>
    @endif
    <p class="small muted">لا يُرسل رمز تحقق إلى المستفيد. يُؤكَّد الحجز فورًا ويظهر «بانتظار الإسناد»، ويُرسل إليه إشعار التأكيد كحجز الموقع.</p>

    <form method="GET" action="{{ route('staff.bookings.create') }}" class="card grid content-start gap-3" aria-labelledby="slot-title">
      <h2 id="slot-title" class="text-[1.15rem]">الخدمة والموعد</h2>
      <label for="service">الخدمة
        <select id="service" name="service" required>
          <option value="">اختر الخدمة</option>
          @foreach ($services as $item)
            <option value="{{ $item->id }}" @selected($service === $item->id)>{{ $item->name }}</option>
          @endforeach
        </select>
      </label>
      <label for="date">اليوم<input id="date" name="date" type="date" dir="ltr" required min="{{ $today }}" value="{{ $date }}"></label>
      <button class="btn btn-g btn-s justify-self-start" type="submit">اعرض المواعيد المتاحة</button>
    </form>

    @if ($slots === [])
      <p class="empty">لا مواعيد متاحة لهذه الخدمة في هذا اليوم.</p>
    @elseif ($slots)
      <form method="POST" action="{{ route('staff.bookings.store') }}" class="card grid content-start gap-3" novalidate aria-labelledby="person-title" data-confirm="تأكيد هذا الحجز للمستفيد؟">
        @csrf
        <input type="hidden" name="service_id" value="{{ $service }}">
        <label for="starts_at">الموعد (بتوقيت الرياض)
          <select id="starts_at" name="starts_at" required>
            @foreach ($slots as $slot)
              <option value="{{ $slot['starts_at'] }}" @selected(old('starts_at') === $slot['starts_at'])>{{ substr($slot['local_start'], 11) }}</option>
            @endforeach
          </select>
          <span class="err">@error('starts_at'){{ $message }}@enderror</span>
        </label>

        <h2 id="person-title" class="text-[1.15rem]">المستفيد</h2>
        <label for="name">الاسم
          <input id="name" name="name" maxlength="150" value="{{ old('name') }}" autocomplete="off" required @error('name') aria-invalid="true" @enderror>
          <span class="err">@error('name'){{ $message }}@enderror</span>
        </label>
        <label for="phone">رقم الجوال
          <input id="phone" name="phone" dir="ltr" inputmode="tel" placeholder="05XXXXXXXX" value="{{ old('phone') }}" autocomplete="off" required @error('phone') aria-invalid="true" @enderror>
          <span class="err">@error('phone'){{ $message }}@enderror</span>
        </label>
        <label for="email">البريد الإلكتروني (اختياري)
          <input id="email" name="email" type="email" dir="ltr" maxlength="191" value="{{ old('email') }}" autocomplete="off" @error('email') aria-invalid="true" @enderror>
          <span class="err">@error('email'){{ $message }}@enderror</span>
        </label>
        <label for="city">المدينة
          <input id="city" name="city" maxlength="150" value="{{ old('city') }}" autocomplete="off" required @error('city') aria-invalid="true" @enderror>
          <span class="err">@error('city'){{ $message }}@enderror</span>
        </label>
        <label for="hospital">المستشفى التابع له
          <input id="hospital" name="hospital" maxlength="150" value="{{ old('hospital') }}" autocomplete="off" required @error('hospital') aria-invalid="true" @enderror>
          <span class="err">@error('hospital'){{ $message }}@enderror</span>
        </label>
        <label for="age">العمر
          <input id="age" name="age" inputmode="numeric" maxlength="3" value="{{ old('age') }}" autocomplete="off" required @error('age') aria-invalid="true" @enderror>
          <span class="err">@error('age'){{ $message }}@enderror</span>
        </label>
        <label for="gender">الجنس
          <select id="gender" name="gender" required @error('gender') aria-invalid="true" @enderror>
            <option value="">اختر</option>
            <option value="male" @selected(old('gender') === 'male')>ذكر</option>
            <option value="female" @selected(old('gender') === 'female')>أنثى</option>
          </select>
          <span class="err">@error('gender'){{ $message }}@enderror</span>
        </label>

        <label class="chk" for="attested"><input id="attested" type="checkbox" name="attested" value="1" required @checked(old('attested'))> أقرّ بأني تحققت من هوية المستفيد ورقم جواله، وأخذت موافقته على الحجز ومشاركة بياناته.</label>
        <span class="err">@error('attested'){{ $message }}@enderror</span>
        <button class="btn btn-p justify-self-start" type="submit">أكّد الحجز</button>
      </form>
    @endif
  @endif
</x-staff-layout>
