<?php
/** Fictional in-memory report. No database access and no sample-record inserts. */
function scenium_demo_report_data(int $year): array {
    $counts=[3,4,5,4,6,8,7,6,5,8,10,12];
    $monthly=[];
    foreach($counts as $i=>$count) $monthly[]=['month'=>$i+1,'count'=>$count];
    $equipment=[
        ['equipment_name'=>'Demo LED Par Light','historical_events'=>60,'historical_quantity'=>240,'upcoming_events'=>3,'upcoming_quantity'=>18,'available_now'=>12,'in_use_now'=>4,'maintenance_now'=>2],
        ['equipment_name'=>'Demo Line Array Speaker','historical_events'=>45,'historical_quantity'=>135,'upcoming_events'=>3,'upcoming_quantity'=>9,'available_now'=>6,'in_use_now'=>2,'maintenance_now'=>1],
        ['equipment_name'=>'Demo Wireless Microphone','historical_events'=>50,'historical_quantity'=>100,'upcoming_events'=>3,'upcoming_quantity'=>6,'available_now'=>8,'in_use_now'=>2,'maintenance_now'=>0],
        ['equipment_name'=>'Demo Moving Head','historical_events'=>30,'historical_quantity'=>90,'upcoming_events'=>2,'upcoming_quantity'=>8,'available_now'=>4,'in_use_now'=>2,'maintenance_now'=>2],
    ];
    $safe=[];
    foreach($equipment as $i=>$row) { unset($row['equipment_name']); $safe[]=['equipment'=>'Equipment '.($i+1)]+$row; }
    $asOf=sprintf('%04d-12-31 23:59:59',$year);
    return ['as_of'=>$asOf,'equipment'=>$equipment,'payload'=>[
        'data_source'=>'FICTIONAL DEMONSTRATION ONLY. All figures are invented examples, not Scenium business records. Explicitly describe this as a demo in the analysis.',
        'year'=>$year,'as_of_date'=>sprintf('%04d-12-31',$year),'timezone'=>'Asia/Manila',
        'current_year_incomplete'=>false,'historical_booking_total'=>array_sum($counts),
        'monthly_historical_bookings'=>$monthly,
        'booking_status_counts_for_selected_event_year'=>['Pending'=>4,'Approved'=>0,'Completed'=>78,'Rejected'=>2,'Cancelled'=>3],
        'current_payment_status_for_approved_completed_events_in_selected_year'=>['Awaiting Quotation'=>2,'Unpaid'=>6,'Partially Paid'=>10,'Fully Paid'=>60],
        'equipment'=>$safe,'equipment_types_total'=>4,'equipment_types_in_ai_report'=>4,
        'definitions'=>[
            'All numbers are fictional demonstration data, with a simulated snapshot at December 31 of the selected year. Never describe these as actual Scenium performance.',
            'Historical counts use Approved/Completed events that have started, grouped by start date. This fictional year is complete.',
            'Payment counts cover the 78 completed events in the sample year, based only on simulated verified payments. They are not revenue.',
            'Equipment historical quantities sum requested units across events, not unique assets or utilization.',
            'Upcoming equipment represents three approved events in January of the following year, within 30 days of the simulated snapshot; outside the selected year.',
            'Stock conditions are at the simulated snapshot. Upcoming cumulative quantities are not simultaneous demand; do not infer shortages.',
            'Equipment labels correspond to the numbered rows on the page. Do not guess equipment names.',
            'One fictional year demonstrates analysis but cannot prove recurring seasonality or forecast real demand.',
        ],
    ]];
}
