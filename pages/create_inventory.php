<?php

require_once "../config/database.php";


// گرفتن تمام قطعات

$parts = $pdo->query("
SELECT id
FROM parts
")->fetchAll();



foreach($parts as $part){


    // گرفتن مراحل هر قطعه

    $operations = $pdo->prepare("

    SELECT id
    FROM operations
    WHERE part_id = ?

    ");

    $operations->execute([
        $part['id']
    ]);


    $operations = $operations->fetchAll();



    foreach($operations as $operation){


        // بررسی اینکه قبلا ساخته نشده باشد

        $check = $pdo->prepare("

        SELECT id
        FROM inventory_stage
        WHERE part_id = ?
        AND operation_id = ?

        ");


        $check->execute([

            $part['id'],
            $operation['id']

        ]);



        if(!$check->fetch()){


            $insert = $pdo->prepare("

            INSERT INTO inventory_stage
            (
            part_id,
            operation_id,
            quantity
            )

            VALUES
            (?,?,0)

            ");



            $insert->execute([

                $part['id'],
                $operation['id']

            ]);


        }


    }


}



echo "Inventory stages created";

?>