<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Missed time-in
    |--------------------------------------------------------------------------
    | Minutes after the shift START with no time-in before an alert is raised.
    */
    'missed_time_in_after_minutes' => (int) env('ATTENDANCE_ALERT_MISSED_IN_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Missed time-out
    |--------------------------------------------------------------------------
    | Minutes after the shift END with a time-in but no time-out before an alert is raised.
    */
    'missed_time_out_after_minutes' => (int) env('ATTENDANCE_ALERT_MISSED_OUT_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Early logout
    |--------------------------------------------------------------------------
    | A time-out this many minutes (or more) before the shift end raises an alert.
    */
    'early_logout_threshold_minutes' => (int) env('ATTENDANCE_ALERT_EARLY_MINUTES', 1),

    /*
    |--------------------------------------------------------------------------
    | Look-back window
    |--------------------------------------------------------------------------
    | How many past days each check re-examines (so nothing is lost if the
    | scheduler was off for a while). Alerts are never sent twice.
    */
    'lookback_days' => (int) env('ATTENDANCE_ALERT_LOOKBACK_DAYS', 2),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    | Notifications older than this many days are deleted by the daily clean-up.
    */
    'retention_days' => (int) env('ATTENDANCE_ALERT_RETENTION_DAYS', 90),

];