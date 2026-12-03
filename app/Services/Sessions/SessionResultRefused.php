<?php

namespace App\Services\Sessions;

use RuntimeException;

/**
 * A business refusal of SessionResults. The message is fixed text: it never carries a
 * reason, a note or any other content of a session (SR controls).
 */
class SessionResultRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            'forbidden' => 'لا تملك صلاحية هذا الإجراء.',
            'booking' => 'لا يقبل هذا الحجز توثيق نتيجة منك: يجب أن يكون مؤكدًا ومسندًا إليك.',
            'not_started' => 'لا تُوثَّق النتيجة قبل بداية الموعد.',
            'recorded' => 'سُجلت نتيجة هذه الجلسة من قبل. لتغييرها اطلب تصحيحًا.',
            'missing' => 'لا توجد نتيجة مسجلة لهذه الجلسة.',
            'pending' => 'توجد مراجعة أو طلب تصحيح مفتوح لهذه الجلسة.',
            'status' => 'تغيرت حالة المراجعة. حدّث الصفحة.',
            'proposal' => 'لم يقدّم المرشد تصحيحًا بعد، فلا يُعتمد شيء. يمكنك إغلاق المراجعة دون تغيير.',
            'input' => 'تحقق من البيانات المدخلة.',
            default => 'تعذّر إكمال الطلب.',
        });
    }
}
