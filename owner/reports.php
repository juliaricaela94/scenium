<?php
require __DIR__.'/../config.php';
require_role('Owner');
require_once __DIR__.'/../includes/report-data.php';
require_once __DIR__.'/../includes/report-ai.php';
require_once __DIR__.'/../includes/report-demo.php';
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Manila');
$now=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));
$modeInput=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['mode']??'live'):($_GET['mode']??'live');
$isDemo=is_string($modeInput) && $modeInput==='demo';
$reportKey=$isDemo?'scenium_ai_demo_report':'scenium_ai_report';
$errorKey=$isDemo?'scenium_ai_demo_error':'scenium_ai_error';
$input=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['year']??null):($_GET['year']??null);
$year=is_scalar($input)?filter_var($input,FILTER_VALIDATE_INT):false;
if($year===false || $year===null || $year<2000 || $year>(int)$now->format('Y')) $year=(int)$now->format('Y');
if($isDemo) $year=(int)$now->format('Y')-1;
if(empty($_SESSION['report_csrf'])) $_SESSION['report_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['report_csrf'];
$error=''; $data=null;
try { $data=$isDemo?scenium_demo_report_data($year):scenium_report_data($db->pdo(),$year,$now); }
catch(Throwable $e) { error_log('Scenium report data failed: '.get_class($e)); $error='Unable to load report data. Please try again later.'; }
if($_SERVER['REQUEST_METHOD']==='POST') {
    $posted=$_POST['csrf']??null;
    if(!is_string($posted)||!hash_equals($csrf,$posted)) {
        http_response_code(403); $error='Please refresh this page and try again.';
    } elseif($data!==null) {
        try {
            $_SESSION[$reportKey]=scenium_ai_generate($data['payload']);
            $_SESSION[$reportKey]['as_of']=$data['as_of'];
            unset($_SESSION[$errorKey]);
        } catch(Throwable $e) {
            $_SESSION[$errorKey]=$e instanceof JsonException
                ? 'Gemini returned an unreadable response. Please try again later.'
                : ($e instanceof RuntimeException?$e->getMessage():'AI analysis is temporarily unavailable.');
        }
        header('Location: reports.php?year='.$year.($isDemo?'&mode=demo':'').'#ai-analysis'); exit;
    }
} elseif($_SERVER['REQUEST_METHOD']!=='GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Method not allowed.');
}
$aiError=$_SESSION[$errorKey]??''; unset($_SESSION[$errorKey]);
$report=$_SESSION[$reportKey]??null;
// Do not show an old analysis next to changed totals or a different selected year.
if(!$data || !is_array($report) || ($report['payload']??null)!==$data['payload']) $report=null;
$keyReady=trim(getenv('GEMINI_API_KEY')?:'')!=='';
$monthNames=['January','February','March','April','May','June','July','August','September','October','November','December'];
?>
<link rel="stylesheet" href="../assets/reports.css?v=1">
<section class="sc-reports">
  <header><span class="owner-label">SCENIUM MANAGEMENT</span><h1>Reports and AI Analysis</h1>
    <p>Booking activity, equipment preparation, and payment status.</p>
    <div class="sc-tools"><a href="dashboard.php">← Back to dashboard</a><button type="button" id="report-print">Print / Save PDF</button></div>
  </header>
  <?php if($isDemo): ?>
  <p class="sc-notice"><strong>DEMO — FICTIONAL SAMPLE DATA</strong><br>
    All figures below are invented examples. No demo records are saved to Supabase.
    This sample uses a completed <?= $year ?> year and a simulated December 31 snapshot.</p>
  <p><a href="reports.php">← Return to actual reports</a></p>
  <?php endif; ?>
  <form method="get" class="sc-tools sc-filter">
    <label for="report-year">Event year</label>
    <input id="report-year" name="year" type="number" min="2000" max="<?= (int)$now->format('Y') ?>" value="<?= $year ?>" <?= $isDemo?'readonly':'' ?> required>
    <?php if($isDemo): ?><input type="hidden" name="mode" value="demo"><?php endif; ?>
    <button type="submit">View report</button>
    <?php if(!$isDemo): ?><button type="submit" name="mode" value="demo">Try Demo Analysis</button><?php endif; ?>
  </form>
  <?php if($error!==''): ?><p role="alert" class="sc-notice"><?= e($error) ?></p><?php endif; ?>
  <?php if($data!==null): $p=$data['payload']; ?>
  <p><?= $isDemo?'Fictional snapshot':'Data retrieved' ?> <?= e($data['as_of']) ?> — Philippine time.</p>
  <section class="sc-panel"><h2>Booking activity — <?= $year ?></h2>
    <p><strong><?= $p['historical_booking_total'] ?></strong> approved or completed events have started in the selected year.</p>
    <p>Pending, rejected, cancelled, and future events are excluded from the monthly chart. <?= $isDemo?'The fictional sample covers a complete year.':'The current month is incomplete. Future months display “—”.' ?></p>
    <div class="sc-months" aria-label="Monthly historical booking totals">
    <?php $max=max(1,...array_column($p['monthly_historical_bookings'],'count'));
    foreach($p['monthly_historical_bookings'] as $row): ?>
      <div class="sc-month"><span><?= e(substr($monthNames[$row['month']-1],0,3)) ?></span>
        <div class="sc-track"><div class="sc-bar" style="width:<?= round(100*($row['count']??0)/$max,2) ?>%"></div></div>
        <strong><?= $row['count']===null?'—':$row['count'] ?></strong></div>
    <?php endforeach; ?></div>
    <h3>All booking statuses for this event year</h3>
    <div class="sc-stats"><?php foreach($p['booking_status_counts_for_selected_event_year'] as $label=>$count): ?>
      <div><span><?= e($label) ?></span><strong><?= $count ?></strong></div>
    <?php endforeach; ?></div>
    <p>This status breakdown includes future events and all statuses; its total can differ from the historical chart.</p>
  </section>
  <section class="sc-panel"><h2>Current payment status</h2>
    <p>Approved and completed bookings starting in <?= $year ?>, including future events. Only payments verified by the secretary count. These are booking counts, not revenue.</p>
    <div class="sc-stats"><?php foreach($p['current_payment_status_for_approved_completed_events_in_selected_year'] as $label=>$count): ?>
      <div><span><?= e($label) ?></span><strong><?= $count ?></strong></div>
    <?php endforeach; ?></div>
    <p>The secretary handles quotations and payment verification.
      <?php if(!$isDemo): ?><a href="payment-status.php">View individual payment statuses →</a><?php else: ?>These are fictional payment counts.<?php endif; ?></p>
  </section>
  <section class="sc-panel"><h2>Equipment preparation</h2>
    <p>Historical quantities cover qualifying events in <?= $year ?>. <?= $isDemo?'Upcoming quantities represent three fictional January events in the following year. Stock conditions are simulated at December 31.':'Upcoming quantities cover approved events starting in the next 30 days from today. Stock conditions are current.' ?></p>
    <p>Quantities sum requests across events; they do not represent simultaneous demand or prove a shortage. The AI analyzes the first 30 equipment types below.</p>
    <div class="sc-table"><table><thead><tr><th>AI label / equipment</th><th>Historical events</th><th>Historical units requested</th><th>Upcoming events</th><th>Upcoming units requested</th><th>Available now</th><th>In use now</th><th>Under maintenance now</th></tr></thead><tbody>
    <?php foreach($data['equipment'] as $i=>$row): ?><tr>
      <th><?= $i<30?'Equipment '.($i+1):'Not sent to AI' ?><br><?= e($row['equipment_name']) ?></th>
      <?php foreach(['historical_events','historical_quantity','upcoming_events','upcoming_quantity','available_now','in_use_now','maintenance_now'] as $key): ?><td><?= (int)$row[$key] ?></td><?php endforeach; ?>
    </tr><?php endforeach; ?>
    <?php if(!$data['equipment']): ?><tr><td colspan="8">No equipment records are available.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>
  <section class="sc-panel" id="ai-analysis"><span class="owner-label">AI-ASSISTED REPORT</span><h2><?= $isDemo?'Demo analysis and suggested actions':'Analysis and suggested actions' ?></h2>
    <p>AI explains the calculated totals; it does not update bookings, equipment, or payments. Review its suggestions against the figures above.</p>
    <p class="sc-privacy">Generating sends the summary counts shown here to Google Gemini. Equipment names are replaced with numbered labels. No customer details, receipts, reference numbers, or payment amounts are sent. Google may use free-tier inputs and outputs to improve its products. Use demo data or company-approved non-sensitive summaries.</p>
    <?php if(!$keyReady): ?><p class="sc-notice">Add GEMINI_API_KEY in Render and deploy to enable generation.</p><?php endif; ?>
    <?php if($aiError!==''): ?><p role="alert" class="sc-notice"><?= e($aiError) ?></p><?php endif; ?>
    <?php if($isDemo): ?><p class="sc-notice"><strong>Demo mode:</strong> Click Generate AI Report to send only these fictional figures to Gemini. The explanation is generated by AI, not prewritten. Model availability and quota limits still apply.</p><?php endif; ?>
    <form method="post" id="ai-report-form">
      <input type="hidden" name="mode" value="<?= $isDemo?'demo':'live' ?>">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="year" value="<?= $year ?>">
      <button type="submit" <?= !$keyReady?'disabled':'' ?>>Generate AI Report</button>
      <span id="ai-progress" role="status" aria-live="polite"></span>
    </form>
    <p>Unchanged results may be reused for up to one hour. New requests have a one-minute cooldown and a server limit of 20 attempts per day; Google's quota may be lower.</p>
    <?php if($report!==null): ?>
      <p><strong><?= $isDemo?'AI-generated DEMO analysis — fictional data':'AI-generated analysis' ?></strong> · <?= e($report['model']) ?> · Generated <?= e(date('Y-m-d H:i:s',$report['created_at'])) ?> Philippine time<?= !empty($report['cached'])?' · Reused saved result':'' ?></p>
      <?php foreach(scenium_ai_sections() as $key=>$label): ?><article class="sc-ai-section"><h3><?= e($label) ?></h3><p><?= nl2br(e($report['sections'][$key])) ?></p></article><?php endforeach; ?>
    <?php else: ?><p>No matching AI analysis yet. Click Generate AI Report to analyze these figures.</p><?php endif; ?>
  </section>
  <?php endif; ?>
</section>
<script src="../assets/reports.js?v=1" defer></script>
