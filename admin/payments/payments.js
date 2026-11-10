function viewReceipt(imagePath) {

    document.getElementById("receiptPreview").src = imagePath;

    document.getElementById("receiptModal").style.display = "flex";
}

function closeReceipt() {

    document.getElementById("receiptModal").style.display = "none";

    document.getElementById("receiptPreview").src = "";
}

var selectedForm = null;

function openConfirmation(button, action) {

    selectedForm = button.closest("form");

    document.getElementById("confirmationModal").style.display = "flex";

    var title = document.getElementById("confirmationTitle");
    var message = document.getElementById("confirmationMessage");
    var confirmButton = document.getElementById("confirmActionBtn");

    if (action === "approve") {

        title.textContent = "Approve Payment?";
        message.textContent =
            "Are you sure you want to approve this payment? The member's contribution will be marked as paid.";

        confirmButton.className = "approve-btn";

    } else {

        title.textContent = "Reject Payment?";
        message.textContent =
            "Are you sure you want to reject this payment? The member will need to submit payment again.";

        confirmButton.className = "reject-btn";
    }

    selectedForm.querySelector('input[name="action"]').value = action;

    confirmButton.onclick = function() {
        selectedForm.submit();
    };
}

function closeConfirmation() {

    document.getElementById("confirmationModal").style.display = "none";

    selectedForm = null;
}
