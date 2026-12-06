(function () {
    $(document).ready(function() {
        $("#deactiveform").submit(function(event) {
            event.preventDefault();
            var data = $("#deactiveform").serialize();

            $.ajax({
                url: "/ajax/account_settings",
                method: "POST",
                dataType: 'json',
                data: data,
                success: function(response) {
                    if(response.success) {
                        window.location.href = response.url;
                    } else if(response.message) {
                        $(".error").show();
                        $(".error").text(response.message || "An error occurred. Please try again later.");
                    }
                },

                error: function(xhr, text, error) {
                    $(".error").show();
                    $(".error").text(error);
                }
            });
        });
    });
})();