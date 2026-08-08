<?php

require_once "config/database.php";
require_once "includes/jdf.php";

$reports = $pdo->query("

SELECT *

FROM daily_reports

ORDER BY created_at DESC

LIMIT 10

")->fetchAll();

?>

<div class="main">

<div class="card">

<h1>📝 گزارش روزانه</h1>

<form method="POST" action="pages/save_report.php">

<label>

گزارش امروز

</label>

<textarea
name="report_text"
rows="6"
maxlength="1500"
style="width:100%;border-radius:12px;padding:15px;box-sizing:border-box;resize:none;"
></textarea>

<br><br>

<button>

ثبت گزارش

</button>

</form>

</div>



<div class="card">

<h2>

آخرین گزارش‌ها

</h2>
<div class="reports-list">

<?php foreach($reports as $report){ ?>

<div class="report-card">

<div class="report-date">

<?php

$time=strtotime($report['created_at']);

echo jdate("Y/m/d H:i",$time);

?>

</div>

<div class="report-text">

<?php echo nl2br(htmlspecialchars($report['report_text'])); ?>

</div>
<a href="pages/edit_report.php?id=<?php echo $report['id']; ?>">

<button class="edit-report-btn">

✏ اصلاح

</button>

</a>

</div>

<?php } ?>

</div>

</div>

</div>