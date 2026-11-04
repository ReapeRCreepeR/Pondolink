
    

var selectedContributionId = null;

function openPayment(id, slot, recipient, date, amount) {

    selectedContributionId = id;

    document.getElementById("selectedSlot").textContent = "Slot " + slot;

    document.getElementById("selectedRecipient").textContent =
        "Recipient: " + recipient;

    document.getElementById("selectedDate").textContent =
        "Due: " + date;

    document.querySelector(".payment-summary h3").textContent =
        "₱" + Number(amount).toFixed(2);

    document.getElementById("paymentModal").style.display = "flex";
}


    function closePayment() {

        document.getElementById("paymentModal").style.display = "none";

    }

    function changePaymentMethod() {

        var method = document.querySelector(
            'input[name="payment_method"]:checked'
        ).value;

        var receiptSection = document.getElementById("receiptSection");
        var cashNote = document.getElementById("cashNote");
        var receiptImage = document.getElementById("receiptImage");

        if (method === "gcash") {

            receiptSection.style.display = "block";
            cashNote.style.display = "none";
            receiptImage.required = true;

        } else {

            receiptSection.style.display = "none";
            cashNote.style.display = "block";
            receiptImage.required = false;

        }

    }


async function submitPayment() {

    var method = document.querySelector(
        'input[name="payment_method"]:checked'
    ).value;

    var receipt = document.getElementById("receiptImage");
    var submitButton = document.querySelector(".submit-btn");

    if (!selectedContributionId) {
        alert("Please select a contribution.");
        return;
    }

    if (method === "gcash" && receipt.files.length === 0) {
        alert("Please upload your GCash payment receipt.");
        return;
    }

    var formData = new FormData();

    formData.append("contribution_id", selectedContributionId);
    formData.append("payment_method", method);

    if (method === "gcash") {
        formData.append("receipt_image", receipt.files[0]);
    }

    submitButton.disabled = true;
    submitButton.textContent = "Submitting...";

    try {

        var response = await fetch("submit-payment.php", {
            method: "POST",
            body: formData
        });

        var result = await response.json();

        if (result.success) {

            alert(result.message);
            window.location.reload();

        } else {

            alert(result.message);

        }

    } catch (error) {

        alert("Something went wrong. Please try again.");

    } finally {

        submitButton.disabled = false;
        submitButton.textContent = "Submit Payment";

    }
}



