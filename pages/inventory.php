<?php

require_once "config/database.php";


// قطعات

$parts = $pdo->query("

SELECT *

FROM parts

ORDER BY id

")->fetchAll();



// آماده مونتاژ (آخرین مرحله هر قطعه)

$ready = [];


foreach($parts as $part){


    $last = $pdo->prepare("

    SELECT 

    operations.name,
    inventory_stage.quantity

    FROM operations

    LEFT JOIN inventory_stage

    ON operations.id = inventory_stage.operation_id

    WHERE operations.part_id = ?

    ORDER BY operations.step_order DESC

    LIMIT 1

    ");


    $last->execute([
        $part['id']
    ]);


    $ready[$part['id']] = $last->fetch();

}



?>


<div class="main">


<div class="card inventory-page">


<h1>
📊 کنترل جریان تولید
</h1>


<p>
وضعیت لحظه‌ای قطعات در مراحل تولید
</p>




<h2>
🔩 آماده مونتاژ
</h2>



<div class="ready-grid">


<?php foreach($parts as $part){ ?>


<div class="ready-card">


<h3>
<?php echo $part['name']; ?>
</h3>


<div class="ready-number">

<?php echo $ready[$part['id']]['quantity'] ?? 0; ?>

</div>


<span>
عدد آماده
</span>


</div>


<?php } ?>


</div>





<h2 class="flow-title">
🏭 جریان تولید قطعات
</h2>





<?php foreach($parts as $part){ ?>


<div class="part-flow">


<h2>

<?php echo $part['name']; ?>

</h2>




<div class="steps">



<?php


$operations = $pdo->prepare("


SELECT

operations.name,

inventory_stage.quantity


FROM operations


LEFT JOIN inventory_stage

ON operations.id = inventory_stage.operation_id


WHERE operations.part_id = ?


ORDER BY operations.step_order


");



$operations->execute([
$part['id']
]);




foreach($operations as $op){



$active = ($op['quantity'] > 0) ? "active-step" : "";

?>


<div class="step <?php echo $active; ?>">



<div class="step-name">

<?php echo $op['name']; ?>

</div>



<div class="step-count">

<?php echo $op['quantity'] ?? 0; ?>

</div>



</div>



<?php } ?>



</div>



</div>



<?php } ?>



</div>


</div>