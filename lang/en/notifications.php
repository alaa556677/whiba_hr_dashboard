<?php

return [
    'check_in_recorded' => ['title' => 'Attendance recorded', 'body' => 'Your check-in was recorded at :time · :site'],
    'check_out_recorded' => ['title' => 'Check-out recorded', 'body' => 'Your check-out was recorded at :time · :site'],
    'missing_checkout' => ['title' => 'No check-out recorded', 'body' => 'No check-out on :date. Send a punch correction if you forgot.'],
    'late_allowance_left' => ['title' => 'Late arrival', 'body' => 'You have :minutes minutes of late allowance left this month'],
    'penalty_warning' => ['title' => 'Warning', 'body' => ':violation on :date. Repeating it leads to deductions.'],
    'deduction_added' => ['title' => 'Deduction added', 'body' => ':violation: :amount :currency deducted (:date)'],
    'request_approved' => ['title' => 'Request approved', 'body' => 'Your :type request has been approved'],
    'request_rejected' => ['title' => 'Request rejected', 'body' => 'Your :type request has been rejected. :note'],
    'request_completed' => ['title' => 'Request completed', 'body' => 'Your :type is ready'],
    'bonus_added' => ['title' => 'Bonus added', 'body' => ':title: :amount :currency added to your pay of :month'],
    'payday' => ['title' => 'Salary paid', 'body' => 'Your :month salary of :net :currency has been paid'],
    'holiday_coming' => ['title' => 'Public holiday', 'body' => ':name on :date. Not deducted from your balance.'],
    'document_expiring' => ['title' => 'Document expiring', 'body' => 'Your :title expires in :month. Please upload a new one.'],
];
