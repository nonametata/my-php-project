<?php

require_once "../config/database.php";


$id = $_GET['id'];


$stmt = $pdo->prepare("

SELECT *

FROM daily_reports

WHERE id=?

");


$stmt->execute([$id]);


$report = $stmt->fetch();


?>


<div class="main">


<div class="card">


<h1>
✏ اصلاح گزارش
</h1>


<form method="POST" action="update_report.php">


<input type="hidden" name="id" value="<?php echo $report['id']; ?>">


<textarea

name="report_text"

rows="8"

style="width:100%;padding:15px;border-radius:12px;"

><?php echo $report['report_text']; ?></textarea>


<br><br>


<button>

ذخیره تغییرات

</button>


</form>


</div>


</div>