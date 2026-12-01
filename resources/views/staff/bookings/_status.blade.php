@if ($booking->is_demo)<span class="pill wait">تجريبي</span>@endif
<span @class(['pill', 'role' => $booking->status === 'confirmed', 'ok' => $booking->status === 'completed', 'wait' => $booking->status === 'held', 'cx' => $booking->status === 'cancelled'])>{{ $booking->statusLabel() }}</span>
