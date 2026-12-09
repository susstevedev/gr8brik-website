(function () {
    $(document).ready(function() {
        const urlparams = new URLSearchParams(window.location.search);
        window.page = 1;

        $("#foward-button").on("click", function() {
            window.page = window.page + 1;
            getCreations(window.page);
        });

        const SERVER_CODES = {
            'NO_LOGIN': 'Please sign in to continue',
            'QUERY_NO_CREATIONS': 'No creations found',
            'ACC_NO_CREATIONS': 'You don\'t have any creations yet',
            'CREATION_404': 'Creation not found',
            'EDIT_GENERIC': 'Failed to update creation',
        }

        window.getCreations = function(page) {
            $.ajax({
                url: "",
                method: "GET",
                data: { my_creations:true,page:page },
                dataType: "json",
                success: function(response) {
                    let elm = $('#creationstab');

                    if(response.success === true && response.creations) {
                        response.creations.forEach(function(r) {
                            let $clone = $($('#gr8-creation-template').html());
                            console.log(r);

                            $clone.find(".creation").attr('data-id', r.model_id);
                            $clone.find(".creation").attr('onclick', `window.editCreation(${r.model_id})`);
                            $clone.find(".creation-title").text(r.title);
                            $clone.find(".meta-author span").text(r.date);
                            $clone.find(".creation-thumbnail").attr("src", r.thumb);
                            $clone.find(".views").append(r.views + ' views');
                            $clone.find(".favs").append(r.likes + ' favorites');
                            $clone.find(".size").append(r.size);
                            $clone.find(".comments").append(r.comments + ' comments');

                            elm.append($clone);
                        });
                        window.mode();
                    } else if(response.creations === null) {
                        $("#foward-button").remove();
                    } else if(response.code) {
                        console.error(response.code);
                        $(`<br /><h4 class='message w3-red w3-card-2 w3-padding w3-round'>${SERVER_CODES[response.code] || 'An error has occured'}</h4>`).insertAfter(elm);
                        $("#foward-button").remove();
                    }
                },
                error: function(xhr, stat, err) {
                    console.error(stat, xhr.status, err);
                }
            });
        }

        window.editCreation = function(id) {
            if(!id) {
                return;
            }

            $(".editingbox").remove();
            $(".message").remove();

            
            $.get("/ajax/config.php", {
                get_csrf_token: true
            }, function(data) {
                console.log(data);
                window.csrf_token = data.csrf_token;
            }, "json")
            .fail(function(xhr, text, err) {
                alert(text);
            });

            $.ajax({
                url: "",
                method: "GET",
                data: { get_creation:true,id:id },
                dataType: "json",
                success: function(response) {
                    let elm = $('#creationstab');

                    if(response.success === true && response.creation) {
                        let res = response.creation;
                        let $clone = $($('#gr8-edit-template').html());
                        let title = res.title;
                        let about = res.description;
                        let tags = res.tags;

                        $clone.find("form").attr('data-id', id);
                        $clone.find("#title").val(title);
                        $clone.find("#about").val(about);
                        $clone.find(".creation-thumbnail").attr('src', res.thumb);
                        $clone.find("#visibility").val(res.visibility);
                        $clone.find("#modeler-open").attr('href', res.modeler_url);
                        $clone.find("#viewer-open").attr('href', res.viewer_url);
                        $clone.find('#can_edit').prop('checked', res.can_edit);
                        $clone.find('#comments_enabled').prop('checked', res.comments_enabled);

                        if(res.legacy === true) {
                            $clone.find("#legacy-warning").removeClass('w3-hide');
                            $clone.find("#title").addClass('w3-disabled').attr('disabled', true);
                            $clone.find("#modeler-open").remove();
                        }

                        if(res.is_removed === true) {
                            $clone.find("#deleted-warning").removeClass('w3-hide');

                            $clone.find("#title").addClass('w3-disabled').attr('disabled', true);
                            $clone.find("#about").addClass('w3-disabled').attr('disabled', true);

                            $clone.find("#visibility").addClass('w3-disabled').attr('disabled', true);

                            $clone.find("#can_edit").addClass('w3-disabled').attr('disabled', true);
                            $clone.find("#comments_enabled").addClass('w3-disabled').attr('disabled', true);

                            $clone.find("label[for='comments_enabled']").addClass('w3-disabled').attr('disabled', true);
                            $clone.find("label[for='can_edit']").addClass('w3-disabled').attr('disabled', true);

                            $clone.find("#tag-input").addClass('w3-disabled').attr('disabled', true);

                            $clone.find("#modeler-open").remove();
                            $clone.find("#viewer-open").remove();
                        }

                        if(res.visibility === 'private') {
                            $clone.find("#viewer-open").remove();
                        }

                        $('body').append($clone);
                        window.mode();

                        function renderTags() {
                            $('#tag-pills').empty();

                            $.each(tags, function(index, tag) {
                                var $pill = $('<span></span>').css({
                                        background: '#eee',
                                        padding: '3px 8px',
                                        marginRight: '5px',
                                        borderRadius: '3px',
                                        border: '1px #ddd solid'
                                    }).text(tag);

                                if(!res.is_removed) {
                                    var $removeBtn = $('<b>&times;</b>').css('cursor', 'pointer').attr('data-index', index).addClass('remove-tag');
                                    $pill.append($removeBtn);
                                }

                                $('#tag-pills').append($pill);
                            });

                            $('#hidden-tags').val(JSON.stringify(tags));
                        }
                        renderTags();

                        $('#tag-input').on('keydown', function(e) {
                            if (e.key === 'Enter' || e.key === ',') {
                                e.preventDefault();
                                var val = $.trim($(this).val()).toLowerCase();

                                if (val && $.inArray(val, tags) === -1) {
                                    tags.push(val);
                                    renderTags();
                                }
                                $(this).val('');
                            }
                        });

                        $('#tag-pills').on('click', '.remove-tag', function() {
                            if(confirm('Are you sure you want to delete this tag?')) {
                                var index = $(this).data('index');
                                tags.splice(index, 1);
                                renderTags();
                            }
                        });

                        $("#edit-creation-form #edit-confirm").on("click", function(e) {
                            e.preventDefault();

                            let payload = {
                                edit: true,
                                id: id,
                                title: $("#edit-creation-form #title").val(),
                                description: $("#edit-creation-form #about").val(),
                                visibility: $("#edit-creation-form #visibility").val(),
                                can_edit: $('#edit-creation-form #can_edit').is(':checked'),
                                comments_enabled: $('#edit-creation-form #comments_enabled').is(':checked'),
                                tags: tags,
                            };

                            $.ajax({
                                url: '',
                                type: 'POST',
                                data: payload,
                                dataType: 'json',
                                success: function(response) {
                                    if(response.success) {
                                        $(".editingbox").remove();
                                        $('#creationstab').children().not('template').remove();
                                        window.getCreations(1);
                                        $(`<h4 class='message w3-light-grey w3-card-2 w3-padding w3-round'>${response.message}</h4>`).insertBefore(elm);
                                        $("html, body").animate({ scrollTop: 0 }, "slow");
                                    } else if(response.code) {
                                        console.error(response.code);
                                        $(".editingbox").remove();
                                        $(`<h4 class='message w3-red w3-card-2 w3-padding w3-round'>${SERVER_CODES[response.code] || 'An error has occured'}</h4>`).insertBefore(elm);
                                        $("html, body").animate({ scrollTop: 0 }, "slow");
                                    }
                                },
                                error: function() {
                                    alert("A server error occurred.");
                                }
                            });
                        });

                        $("#edit-creation-form #edit-delete").on("click", function(e) {
                            e.preventDefault();

                            if(confirm('Are you sure you want to permanetly delete this Creation? This CANNOT BE UNDONE! EVERYTHING ASSOCIATED WITH IT WILL BE HARD DELETED! Like, forever. I\'ve considered moving it to a soft delete system multiple times.')) {
                                $.ajax({
                                    type: "POST",
                                    data: { id: id, csrf_token: window.csrf_token, delete: true },
                                    dataType: "json",
                                    success: function(response) {
                                        if (response.success) {
                                            alert(response.success);
                                            $(".editingbox").remove();
                                            $('#creationstab').children().not('template').remove();
                                            window.getCreations(1);
                                        } else if(response.error) {
                                            console.error(response.error);
                                            $(".editingbox").remove();
                                            $(`<h4 class='message w3-red w3-card-2 w3-padding w3-round'>${response.error}</h4>`).insertBefore(elm);
                                            $("html, body").animate({ scrollTop: 0 }, "slow");
                                        }
                                    },
                                    error: function() {
                                        alert("An error occurred. Please try again later.");
                                    }
                                });
                            }
                        });
                    } else if(response.code) {
                        console.error(response.code);
                        $(`<h4 class='message w3-red w3-card-2 w3-padding w3-round'>${SERVER_CODES[response.code] || 'An error has occured'}</h4>`).insertBefore(elm);
                        $("html, body").animate({ scrollTop: 0 }, "slow");
                    }
                },
                error: function(xhr, stat, err) {
                    console.error(stat, xhr.status, err);
                }
            });
        }

        getCreations(1);

        const edit_id = urlparams.get('edit');
        if(edit_id) {
            window.editCreation(edit_id);
        }
    });
})();