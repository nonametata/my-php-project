<?php

date_default_timezone_set('Asia/Tehran');

require_once "config/database.php";


$page = $_GET['page'] ?? 'dashboard';


echo "PAGE = " . htmlspecialchars($page);


include "includes/header.php";
include "includes/sidebar.php";


if ($page == "batch") {

    include "pages/batch.php";

}
elseif ($page == "inventory") {

    include "pages/inventory.php";

}
elseif ($page == "assembly") {

    include "pages/assembly.php";

}
elseif ($page == "reports") {

    include "pages/reports.php";

}
elseif ($page == "expenses") {

    include "pages/expenses.php";

}
elseif ($page == "sales") {
    include "pages/sales.php";
}
else {

    include "pages/dashboard.php";

}


include "includes/footer.php";

?>