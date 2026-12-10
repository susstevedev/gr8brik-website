(function () {
    $(document).ready(function() {
        $("#registerForm").on('submit', function (event) {
            event.preventDefault();
            var prev_btn_text = $("#registerBtn").html();

            $("#registerBtn").html('<img src="/img/loading.gif" style="width: 20px; height: 20px;" />');
            $("#registerBtn").prop("disabled", true);

            $.ajax({
                url: "../ajax/auth",
                method: "POST",
                dataType: 'json',
                data: $(this).serialize(),
            }).done(function(res) {
                if(res.success === true) {
                    if(res.href) {
                        window.location.href = res.href;
                    } else {
                        window.location.reload();
                    }
                } else {
                    $("#ajax-error").show().text(res.error);
                    $("#ajax-error").delay(5000).fadeOut(2500, function() {
                        $("#ajax-error").text('');
                    });
                }
            }).fail(function(xhr, text, err) {
                $("#ajax-error").show().text(xhr.responseJSON.error);
                $("#ajax-error").delay(5000).fadeOut(2500, function() {
                    $("#ajax-error").text('');
                });
            }).always(function() {
                $("#registerBtn").html(prev_btn_text);
                $("#registerBtn").prop("disabled", false);
            });
        });

        $("#loginBtn").click(function(event) {
            event.preventDefault();

            var mail = $("#loginForm input[name='mail']").val();
            var pwd = $("#loginForm input[name='pwd']").val();
            var remember = $("#loginForm input[name='remember']").prop("checked");
            var prevBtnText = $("#loginBtn").html();
            
            $("#loginBtn").html('<img src="/img/loading.gif" style="width: 20px; height: 20px;" />');
            $("#loginBtn").prop("disabled", true);

            $.ajax({
                url: '/ajax/auth',
                method: "POST",
                dataType: 'json',
                data: { login: true, mail: mail, pwd: pwd, remember: remember },
                success: function(response) {
                    $("#loginBtn").html(prevBtnText);
                    $("#loginBtn").prop("disabled", false);

                    if(response.success === true) {
                        if(response.href) {
                            window.location.href = response.href;
                        } else {
                            window.location.reload();
                        }
                    } else {
                        do_errors(response);
                    }
                },

                error: function(xhr, text, err) {
                    $("#loginBtn").html(prevBtnText);
                    $("#loginBtn").prop("disabled", false);

                    var response = JSON.parse(xhr.responseText);
                    console.error(text + ' ' + xhr.status + ' ' + err);

                    do_errors(response);
                }
            });
        });

        function do_errors(response) {
            if(response.popup) {
                let $popup = $('#popup-template-contain');
                let $clone = $($('#popup-template').html());

                $clone.find("#popup-title").text(response.title);
                $clone.find("#popup-text").text(response.popup);

                if(response.extras) {
                    $clone.find("#popup-extra").removeClass('w3-hide').text(response.extras);
                }

                if(response.links) {
                    $clone.find('.popup-buttons .cancel-btn').text(response.links.btn_cancel);
                    $clone.find('.popup-buttons .main-btn').text(response.links.btn);
                    $clone.find('.popup-buttons .main-btn').attr('href', response.links.goto);
                }
                $popup.append($clone);
                $popup.find("#popup").show();

                $(".popup-close").click(function(event) {
                    $("#popup").remove();
                });
            } else {
                $("#error").show()
                $("#error-text").text(response.error);
                $("#error").delay(5000).fadeOut(2500, function() {
                    $("#error-text").text('');
                });
            }
        }

        $("#forgotForm").on('submit', function (event) {
            event.preventDefault();

            var btn = $('#forgotBtn');
            var prevBtnText = btn.html();

            btn.html('<i class="fa fa-refresh fa-spin" aria-hidden="true"></i>');
            btn.prop("disabled", true);

            $.ajax({
                url: '/ajax/auth',
                method: "POST",
                dataType: 'json',
                data: $(this).serialize(),
                success: function(response) {
                    if(response.success === true) {
                        $("#forgotForm").hide();
                        $("#successForm").show();
                        $("#successForm .success").text(response.message);
                    } else if(response.error) {
                        $("#ajax-error").show().text(response.error);
                        $("#ajax-error").delay(5000).fadeOut(2500, function() {
                            $("#ajax-error").text('');
                        });
                    }
                },

                error: function(xhr, text, err) {
                    console.error(text, xhr, err);

                    $("#ajax-error").show().text(err);
                    $("#ajax-error").delay(5000).fadeOut(2500, function() {
                        $("#ajax-error").text('');
                    });
                }
            }).always(function() {
                btn.html(prevBtnText).prop("disabled", false);
            });
        });

        $("#changeForm").on('submit', function (event) {
            event.preventDefault();

            var btn = $('#changeBtn');
            var prevBtnText = btn.html();

            btn.html('<i class="fa fa-refresh fa-spin" aria-hidden="true"></i>');
            btn.prop("disabled", true);

            $.ajax({
                url: '/ajax/auth',
                method: "POST",
                dataType: 'json',
                data: $(this).serialize(),
                success: function(response) {
                    if(response.success === true) {
                        $("#changeForm").hide();
                        $("#successForm").show();
                        $("#successForm .success").text(response.message);
                    } else if(response.error) {
                        $("#ajax-error").show().text(response.error);
                        $("#ajax-error").delay(5000).fadeOut(2500, function() {
                            $("#ajax-error").text('');
                        });
                    }
                },

                error: function(xhr, text, err) {
                    console.error(text, xhr, err);

                    $("#ajax-error").show().text(err);
                    $("#ajax-error").delay(5000).fadeOut(2500, function() {
                        $("#ajax-error").text('');
                    });
                }
            }).always(function() {
                btn.html(prevBtnText).prop("disabled", false);
            });
        });
    });
})();