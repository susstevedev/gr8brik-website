(function () {
    $(document).ready(function() {
        $(document).on("click", ".revoke-session", function(event) {
            event.preventDefault();
            let session = $(this).data("id");
            let btn = $(this);
            let form = $(this).parent();
            
            btn.text = "...";

            $.ajax({
                url: "/ajax/auth",
                method: "GET",
                data: { revoke: true, tokenId: session },
                success: function(response) {
                    if(response.success) {
                        form.remove();
                        var amount = parseInt($('#session-amount').text());
                        $('#session-amount').text(amount - 1);
                    }
                },
                error: function(xhr, text, error) {
                    console.error("error: ", xhr, text, error);
                    alert(error);
                }
            });
        });
        
        $(document).on("click", "#original", function() {
            $(this).hide();
            $(this).siblings("#complete").show();
        });

        $(document).on("click", "#complete", function() {
            $(this).hide();
            $(this).siblings("#original").show();
        });
    });
})();