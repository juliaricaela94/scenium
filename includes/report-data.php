<?php
// Read-only analytics. No customer details, receipts, references, or notes are fetched.
function scenium_report_data(PDO $pdo, int $year, DateTimeImmutable $now): array {
    $start = sprintf('%04d-01-01 00:00:00', $year);
    $end = sprintf('%04d-01-01 00:00:00', $year + 1);
    $asOf = $now->format('Y-m-d H:i:s');
    $query = static function(string $sql, array $args = []) use ($pdo): array {
        $s = $pdo->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC);
    };
    $pdo->beginTransaction();
    try {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $months = array_fill(1, 12, 0);
        foreach ($query("SELECT EXTRACT(MONTH FROM start_datetime)::int AS month, COUNT(*)::int AS count
            FROM scenium.booking WHERE booking_status IN ('Approved','Completed')
            AND start_datetime >= ? AND start_datetime < ? AND start_datetime <= ?
            GROUP BY 1 ORDER BY 1", [$start,$end,$asOf]) as $row) {
            $months[(int)$row['month']] = (int)$row['count'];
        }
        $status = $query('SELECT booking_status AS status, COUNT(*)::int AS count
            FROM scenium.booking WHERE start_datetime >= ? AND start_datetime < ?
            GROUP BY booking_status ORDER BY booking_status', [$start,$end]);
        $payments = $query("SELECT payment_state, COUNT(*)::int AS count FROM (
            SELECT CASE WHEN q.booking_id IS NULL THEN 'Awaiting Quotation'
                WHEN COALESCE(p.paid,0) <= 0 THEN 'Unpaid'
                WHEN COALESCE(p.paid,0) >= q.total_amount THEN 'Fully Paid'
                ELSE 'Partially Paid' END AS payment_state
            FROM scenium.booking b
            LEFT JOIN scenium.booking_payment_quote q ON q.booking_id=b.booking_id
            LEFT JOIN (SELECT booking_id,SUM(amount) AS paid FROM scenium.booking_payment
                WHERE payment_status='Verified' GROUP BY booking_id) p ON p.booking_id=b.booking_id
            WHERE b.start_datetime >= ? AND b.start_datetime < ?
              AND b.booking_status IN ('Approved','Completed')
        ) states GROUP BY payment_state ORDER BY payment_state", [$start,$end]);
        $equipment = $query("SELECT e.equipment_id, e.equipment_name,
            COALESCE(h.events,0)::int AS historical_events,
            COALESCE(h.quantity,0)::int AS historical_quantity,
            COALESCE(f.events,0)::int AS upcoming_events,
            COALESCE(f.quantity,0)::int AS upcoming_quantity,
            COALESCE(u.available,0)::int AS available_now,
            COALESCE(u.in_use,0)::int AS in_use_now,
            COALESCE(u.maintenance,0)::int AS maintenance_now
            FROM scenium.equipment e
            LEFT JOIN (SELECT i.equipment_id,COUNT(DISTINCT b.booking_id) AS events,SUM(i.quantity) AS quantity
                FROM scenium.booking_item i JOIN scenium.booking b ON b.booking_id=i.booking_id
                WHERE b.booking_status IN ('Approved','Completed') AND b.start_datetime >= ?
                  AND b.start_datetime < ? AND b.start_datetime <= ? GROUP BY i.equipment_id) h
                ON h.equipment_id=e.equipment_id
            LEFT JOIN (SELECT i.equipment_id,COUNT(DISTINCT b.booking_id) AS events,SUM(i.quantity) AS quantity
                FROM scenium.booking_item i JOIN scenium.booking b ON b.booking_id=i.booking_id
                WHERE b.booking_status='Approved' AND b.start_datetime >= ? AND b.start_datetime < ?
                GROUP BY i.equipment_id) f ON f.equipment_id=e.equipment_id
            LEFT JOIN (SELECT equipment_id,
                COUNT(*) FILTER (WHERE status='Available') AS available,
                COUNT(*) FILTER (WHERE status='In Use') AS in_use,
                COUNT(*) FILTER (WHERE status='Under Maintenance') AS maintenance
                FROM scenium.equipment_unit GROUP BY equipment_id) u ON u.equipment_id=e.equipment_id
            ORDER BY historical_quantity DESC,e.equipment_id", [$start,$end,$asOf,$asOf,$now->modify('+30 days')->format('Y-m-d H:i:s')]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    $last = $year === (int)$now->format('Y') ? (int)$now->format('n') : 12;
    $monthly = [];
    foreach ($months as $m=>$count) $monthly[] = ['month'=>$m,'count'=>$m <= $last ? $count : null];
    // AI sees numeric equipment labels, not arbitrary names stored in the database.
    $safeEquipment = [];
    foreach (array_slice($equipment,0,30) as $i=>$row) {
        $entry = ['equipment'=>'Equipment '.($i+1)];
        foreach (['historical_events','historical_quantity','upcoming_events','upcoming_quantity','available_now','in_use_now','maintenance_now'] as $key) $entry[$key]=(int)$row[$key];
        $safeEquipment[]=$entry;
    }
    $fixedStatuses=['Pending'=>0,'Approved'=>0,'Completed'=>0,'Rejected'=>0,'Cancelled'=>0];
    foreach($status as $row) if(array_key_exists($row['status'],$fixedStatuses)) $fixedStatuses[$row['status']]=(int)$row['count'];
    $paymentCounts=['Awaiting Quotation'=>0,'Unpaid'=>0,'Partially Paid'=>0,'Fully Paid'=>0];
    foreach($payments as $row) $paymentCounts[$row['payment_state']]=(int)$row['count'];
    $payload = [
        'year'=>$year,'as_of_date'=>$now->format('Y-m-d'),'timezone'=>'Asia/Manila',
        'current_year_incomplete'=>$year===(int)$now->format('Y'),
        'historical_booking_total'=>array_sum($months),'monthly_historical_bookings'=>$monthly,
        'booking_status_counts_for_selected_event_year'=>$fixedStatuses,
        'current_payment_status_for_approved_completed_events_in_selected_year'=>$paymentCounts,
        'equipment'=>$safeEquipment,'equipment_types_total'=>count($equipment),
        'equipment_types_in_ai_report'=>count($safeEquipment),
        'definitions'=>[
            'Historical counts use Approved/Completed events that have started, grouped by start date.',
            'The current month is incomplete; null months are future, not zero.',
            'Payment statuses are current, based only on secretary-verified payments, not historical balances or revenue.',
            'Equipment historical quantities sum requested units across events, not unique assets or utilization.',
            'Upcoming equipment means approved events starting in the next 30 days from today, independent of selected year.',
            'Stock conditions are current. Upcoming cumulative quantities are not simultaneous demand; do not infer shortages.',
            'Equipment labels match the numbered rows in the website; first 30 types ordered by historical quantity.',
            'Missing records cannot be distinguished from inactivity. One year cannot establish recurring seasonality.',
        ],
    ];
    return ['payload'=>$payload,'equipment'=>$equipment,'as_of'=>$asOf];
}
