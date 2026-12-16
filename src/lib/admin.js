(function () {
    $(document).ready(function() {
        $("#appealAdmin").on('submit', function (event) {
            event.preventDefault();
            var submitBtn = event.originalEvent.submitter;
            var params = $(this).serialize() + "&" + $.param($(submitBtn));

            $.ajax({
                url: "",
                method: "POST",
                dataType: 'json',
                data: params,
            }).done(function(res) {
                if(res.success === true) {
                    window.location.reload();
                } else {
                    alert(res.message);
                }
            }).fail(function(xhr, text, err) {
                alert(xhr.responseJSON.message);
            });
        });

        $("#appealUser").on('submit', function (event) {
            event.preventDefault();

            $.ajax({
                url: "",
                method: "POST",
                dataType: 'json',
                data: $(this).serialize(),
            }).done(function(res) {
                if(res.success === true) {
                    $("#pageTwo .header").text(res.header);
                    $("#pageTwo .text").text(res.message);
                    $("#pageOne").hide();
                    $("#pageTwo").show();
                } else {
                    alert(res.message);
                }
            }).fail(function(xhr, text, err) {
                alert(xhr.responseJSON.message);
            });
        });
    });
})();