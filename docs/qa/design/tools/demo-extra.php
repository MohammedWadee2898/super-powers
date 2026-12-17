<?php
// Extra reference data and secondary records so those pages are not empty.
use App\Models\{Area, Branch, DisconnectionList, DisconnectionListItem, Governorate, MessageBatch, ReadingCycle, SubArea, Subscription, User};
$gov = Governorate::factory()->create(['name' => 'محافظة غزة']);
Governorate::factory()->create(['name' => 'محافظة خانيونس']);
$area = Area::factory()->create(['name' => 'منطقة الرمال', 'governorate_id' => $gov->id]);
SubArea::factory()->create(['name' => 'حي الشيخ عجلين', 'area_id' => $area->id]);
$owner = User::query()->where('username', 'owner')->first();
foreach (Branch::all() as $b) { try { ReadingCycle::factory()->create(['branch_id' => $b->id, 'created_by' => $owner->id]); } catch (Throwable $e) { echo 'cycle: '.$e->getMessage().PHP_EOL; } }
try { $l = DisconnectionList::factory()->create(['created_by' => $owner->id, 'branch_id' => 1]); echo "dl ok\n"; } catch (Throwable $e) { echo 'dl: '.substr($e->getMessage(), 0, 200).PHP_EOL; }
try { MessageBatch::factory()->create(); echo "mb ok\n"; } catch (Throwable $e) { echo 'mb: '.substr($e->getMessage(), 0, 200).PHP_EOL; }
