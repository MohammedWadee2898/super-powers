<?php
$t = \App\Models\Tenant::query()->where('id', 'alnoor')->first() ?? \App\Models\Tenant::query()->first();
tenancy()->initialize($t);
$map = [
 'sami' => ['subscriptions.view','subscriptions.create','subscriptions.update','subscriptions.archive','meter_boxes.view','meter_readings.view','meter_readings.record','meter_readings.approve','meter_readings.correct','meter_readings.browse_weeks','reading_assignments.view','reading_assignments.manage','reading_assignments.approve','reading_assignments.print_sheets','reading_assignments.review','collections.view','collections.record','collections.record_cash','collections.record_transfer','collections.record_late','collections.close_boxes','collections.send_boxes','collections.manage_branch_closings','collections.charge','collections.discount','collections.clearing','closings.prepare','closings.view','reports.view','reports.export','messages.view','messages.send','branches.view','tariffs.view','circuit_breakers.view','users.view'],
 'yaser' => ['subscriptions.view','collections.view','collections.record','collections.record_cash','collections.record_transfer','collections.close_boxes','collections.send_boxes','closings.view'],
 'mona'  => ['subscriptions.view','collections.view','collections.record','collections.record_cash','collections.record_transfer','collections.close_boxes','collections.send_boxes','closings.view'],
 'huda'  => ['subscriptions.view','meter_readings.view','meter_readings.record','reading_assignments.view'],
 'rami'  => ['subscriptions.view','meter_readings.view','meter_readings.record','reading_assignments.view'],
 'laila' => ['subscriptions.view','collections.view','collections.record','collections.record_cash','collections.record_transfer','collections.charge','collections.discount','collections.clearing','collections.correct','closings.view','closings.audit','reports.view','reports.view_all','reports.export','reports.debt_aging','messages.view','messages.send'],
 'omar'  => ['subscriptions.view','collections.view','closings.view','closings.audit','closings.view_all','reports.view','reports.view_all','reports.transaction_audit','reports.export'],
];
foreach ($map as $u => $keys) {
  $user = \App\Models\User::where('username', $u)->first();
  $ids = \App\Models\Permission::whereIn('key', $keys)->pluck('id');
  $user->permissions()->syncWithoutDetaching($ids);
  echo $u, ' ', $ids->count(), '/', count($keys), PHP_EOL;
}
