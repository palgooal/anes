<x-staff-layout title="تذكير جلسات الغد" :subtitle="$date" active="bk">
  @include('staff.bookings._nav', ['current' => 'reminders', 'switch' => 'staff.bookings.reminders'])
  <p class="note">التذكير اليدوي بديل مقترح بانتظار موافقة الجمعية، ولا يُغلق متطلب التذكير الآلي. النظام لا يرسل شيئًا من هذه الصفحة: افتح واتساب، وأرسل الرسالة، ثم سجّل التذكير.</p>

  <div class="list">
    @forelse ($bookings as $booking)
      <article class="item" data-booking="{{ $booking->id }}">
        <div class="col-span-full grid gap-1">
          <div class="sec-h">
            <h4><a href="{{ route('staff.bookings.show', $booking->reference) }}"><bdi>{{ $booking->reference }}</bdi></a> · <span class="num">{{ $booking->localTime() }}</span></h4>
            <span class="tags">
              @include('staff.bookings._status')
              @if ($booking->reminded_at)
                <span class="pill ok">سُجل التذكير</span>
              @elseif ($booking->needsReminder())
                <span class="pill wait">بانتظار التذكير</span>
              @else
                <span class="pill">لا تذكير: حُدد الموعد قبل أقل من ٢٤ ساعة</span>
              @endif
            </span>
          </div>
          <p>{{ $booking->name }} · {{ $booking->service->name }} · {{ $booking->assigned_at ? 'المرشد: '.$booking->provider->user->name : 'بانتظار الإسناد' }}</p>
        </div>
        @if ($booking->needsReminder() && ! $booking->reminded_at && $booking->allowsMessages())
          <div class="acts">
            <a class="btn btn-wa btn-s" target="_blank" rel="noopener noreferrer" href="https://wa.me/{{ $booking->phone }}?text={{ rawurlencode("السلام عليكم. نذكّرك بموعدك غدًا {$date} الساعة {$booking->localTime()} بتوقيت الرياض. رقم الحجز: {$booking->reference}") }}">افتح رسالة واتساب</a>
            <form method="POST" action="{{ route('staff.bookings.reminded', $booking->reference) }}" data-confirm="تسجيل أنك أرسلت التذكير؟">
              @csrf
              <button class="btn btn-g btn-s" type="submit">سجّل التذكير</button>
            </form>
          </div>
        @endif
      </article>
    @empty
      <p class="empty">لا توجد جلسات مؤكدة غدًا.</p>
    @endforelse
  </div>
</x-staff-layout>
