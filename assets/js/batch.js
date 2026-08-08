document.addEventListener("DOMContentLoaded", function(){


    let part = document.getElementById("part_id");


    if(part){

        part.addEventListener("change", function(){

            let part_id = this.value;


            fetch("ajax/get_operations.php?part_id=" + part_id)

            .then(response => response.json())

            .then(data => {


                let operationSelect =
                document.getElementById("operation_id");


                if(!operationSelect) return;


                operationSelect.innerHTML="";


                data.forEach(function(operation){


                    let option=document.createElement("option");

                    option.value=operation.id;

                    option.text=operation.name;


                    operationSelect.appendChild(option);


                });


                if(data.length>0){

                    getMachine(data[0].id);

                }


            });


        });


    }




    let operation =
    document.getElementById("operation_id");


    if(operation){

        operation.addEventListener("change",function(){

            getMachine(this.value);

        });

    }



});





function getMachine(operation_id){


    fetch("ajax/get_operation_detail.php?id="+operation_id)

    .then(response=>response.json())

    .then(data=>{


        let machine =
        document.getElementById("machine_name");


        if(machine){

            machine.value=data.machine_name;

        }


    });


}





function toggleBatch(btn){


    let card =
    btn.closest(".batch-card-min");


    let box =
    card.querySelector(".batch-details");



    box.classList.toggle("show");



    if(box.classList.contains("show")){

        btn.innerHTML="بستن جزئیات";

    }else{

        btn.innerHTML="جزئیات بیشتر";

    }


}
console.log("batch js loaded");


window.toggleBatch = toggleBatch;
function showTicketForm(btn){

    let form = btn.nextElementSibling;

    if(form.style.display=="none"){

        form.style.display="block";

    }else{

        form.style.display="none";

    }

}