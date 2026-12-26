<?php
    require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/creation.php';

    if (isset($_POST['reportv2'])) {
        require_once __DIR__ . '/ajax/report.php';
        exit;
    }

    $conn = Database::get(DB_NAME2);

    if(isset($_GET['pubId'])) {
        $use_pub_id = true;
    } else if(isset($_GET['id'])) {
        $use_pub_id = false;
    } else {
        http_response_code(400);
        exit;
    }

    $model_id = $_GET['id'] ?? urldecode($_GET['pubId']);

    $data = json_decode(fetch_build($model_id, $_SESSION['csrf'], $use_pub_id), true);

    $message = null;
    $error = null;
    $is_admin = false;
    $loggedin = false;

    if(loggedin() && isset($current_user)) {
        $is_admin = $current_user->admin ? true : false;
        $loggedin = true;
        $id = $current_user->id ?? 0;
    }

    if (isset($data['message'])) {
        if(http_response_code() === 404) {
            echo file_get_contents('lib/static/404.html');
            exit;
        } else {
            $error = $data['message'];
        }
    } else {
        if(isset($data['soft_message']) && !empty($data['soft_message'])) {
            $message = $data['soft_message'];
        }
    }

    if (isset($_POST['delete_model'])) {
        header('Content-Type: application/json');
        $model_id = (int)$_POST['model_id'];

        if ($_SESSION['csrf'] === $_POST['csrf_token']) {
            if ($loggedin && $is_admin) {
                $conn = new mysqli(DB_SERVER, DB_USER, DB_PASSWORD, DB_NAME2);

                $sql = "SELECT id, removed FROM model WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $model_id);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($row = $result->fetch_assoc()) {
                    $sql2 = "UPDATE model SET removed = 1 WHERE id = ?";

                    if($row['removed']) {
                        $sql2 = "UPDATE model SET removed = 0 WHERE id = ?";
                    }

                    $stmt2 = $conn->prepare($sql2);
                    $stmt2->bind_param("i", $model_id);

                    if ($stmt2->execute()) {
                        echo json_encode(['success' => 'Creation updated']);
                    } else {
                        echo json_encode(['error' => 'Error deleting model listing']);
                    }
                } else {
                    echo json_encode(['error' => 'Creation not found']);
                }
            } else {
                echo json_encode(['error' => 'An authentication error has occured']);
            }
        } else {
            echo json_encode(['error' => 'Oops! Your CSRF token seems to be invalid.']);
        }
        exit;
    }

    if (isset($_POST['delete_comment'])) {
        header('Content-Type: application/json');
        $comment_id = (int)$_POST['id'];

        if ($_SESSION['csrf'] === $_POST['csrf_token']) {
            if ($loggedin) {
                $conn = new mysqli(DB_SERVER, DB_USER, DB_PASSWORD, DB_NAME2);

                $sql = "SELECT id, hidden, user, model FROM comments WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $comment_id);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($row = $result->fetch_assoc()) {
                    if(trim($row['user']) === trim($id) || $is_admin) {
                        $sql2 = "UPDATE comments SET hidden = 1 WHERE id = ?";
                        $type = 'delete';
                        $model_id = $row['model'];

                        if($row['hidden']) {
                            $sql2 = "UPDATE comments SET hidden = 0 WHERE id = ?";
                            $type = 'restore';
                        }

                        $stmt2 = $conn->prepare($sql2);
                        $stmt2->bind_param("i", $comment_id);

                        if ($stmt2->execute()) {
                            echo json_encode(['success' => 'Comment updated', 'type' => $type, 'admin' => $is_admin]);
                        } else {
                            echo json_encode(['error' => 'Error deleting comment']);
                        }
                    } else {
                        echo json_encode(['error' => 'An authentication error has occured']);
                    }
                } else {
                    echo json_encode(['error' => 'Comment not found']);
                }
            } else {
                echo json_encode(['error' => 'Not logged in']);
            }
        } else {
            echo json_encode(['error' => 'Oops! Your CSRF token seems to be invalid.']);
        }
        exit;
    }

    $model_embed = htmlspecialchars("<iframe src='" . APP_URL . "/viewer.html?model=" . urlencode($model_id) . "' id='model_embed' title='model_embed' width='300' height='200'></iframe>");

    $pageTitle = ($data['name'] ?? "Unnamed Creation") . " by " . ($data['user']['name'] ?? 'A User');
    $pageDesc = 'View a 3d model of ' . ($data['name'] ?? "") . ' and related on Gr8Brik';
    $pageCanonical = APP_URL . '/creations/' . ($model_id ?? null);
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
?>

    <script type="text/javascript">
        window.embed_model = <?php echo $model_id ?>;
        window.viewer_auth = '<?php echo isset($_SESSION['viewer_auth']) ? $_SESSION['viewer_auth'] : null ?>';
    </script>
    <script type="text/javascript" src="/lib/creation.js"></script>
    <script type="text/javascript" src="/lib/attachment.js"></script>

    <div id="report-comment" class="w3-modal" style="z-index: 999999">
        <div class="w3-modal-content w3-card-2 w3-light-grey w3-center">
            <div class="w3-container">
                <span onclick="$('#reportCommentForm')[0].reset();$('#report-comment').hide();" class="w3-button w3-large w3-red w3-hover-white w3-display-topright">&times;</span>
                <form id="reportCommentForm">
                    <h2>Why do you want to report this content?</h2>
                    <b>You can only report content when it violates our <a href="/rules?src=creation" target="_blank"><i class="fa fa-external-link" aria-hidden="true"></i>rules</a>.</b><br />
                    <input type="radio" name="reason" value="violent" class="w3-check"> <label>Violent or extreme content</label><br />
                    <input type="radio" name="reason" value="misinformation" class="w3-check"> <label>Misinformation/disinformation</label><br />
                    <input type="radio" name="reason" value="inappropriate" class="w3-check"> <label>Inappropriate content</label><br />
                    <input type="radio" name="reason" value="harrasing-me" class="w3-check"> <label>Harassing me or others</label><br />
                    <input type="radio" name="reason" value="spam" class="w3-check"> <label>Spam</label><br />
                    <input type="radio" name="reason" value="underage" class="w3-check"> <label>User is under 13</label><br />
                    <input type="radio" name="reason" value="copyright" class="w3-check"> <label>Copyrighted content</label><br />
                    <input type="radio" name="reason" value="other" class="w3-check" id="otherReasonToggle"> <label>Something else</label><br /><br />

                    <textarea class="w3-input w3-card-2 w3-hover-shadow w3-mobile w3-round" name="other" id="otherReason" placeholder="Explain more..." rows="4"></textarea><br />

                    <span class="w3-btn w3-large w3-white w3-hover-blue w3-round-small" onclick="$('#reportCommentForm')[0].reset();$('#report-comment').hide();">Close</span>
                    <button type="submit" class="w3-btn w3-large w3-white w3-hover-red w3-round-small">Report</button>
                </form>
            </div>
        </div>
    </div>

    <div id="delete-model" class="w3-modal" style="z-index: 999999">
        <div class="w3-modal-content w3-card-2 w3-light-grey w3-center">
            <div class="w3-container">
                <span onclick="$('#delete-model').hide();" class="w3-button w3-large w3-red w3-hover-white w3-display-topright">&times;</span>
                <form id="deleteModelForm">
                    <h2>Are you sure you want to <?php echo $data['is_removed'] ? 'restore' : 'remove'; ?> this creation?</h2>

                    <input type="hidden" name="model_id" value="<?php echo $model_id; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf']; ?>">
                    <input type="hidden" name="delete_model" value="1">

                    <span class="w3-btn w3-large w3-white w3-hover-blue w3-round-small" onclick="$('#delete-model').hide();">No</span>
                    <button type="submit" class="w3-btn w3-large w3-white w3-hover-red w3-round-small">Yes</button>
                </form>
            </div>
        </div>
    </div>

    <div id="delete-comment" class="w3-modal" style="z-index: 999999">
        <div class="w3-modal-content w3-card-2 w3-light-grey w3-center">
            <div class="w3-container">
                <span onclick="$('#delete-comment').hide();" class="w3-button w3-large w3-red w3-hover-white w3-display-topright">&times;</span>
                <form id="deleteCommentForm">
                    <h2>Are you sure you want to delete/restore this comment?</h2>

                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf']; ?>">
                    <span class="w3-btn w3-large w3-white w3-hover-blue w3-round-small" onclick="$('#delete-comment').hide();">No</span>
                    <button type="submit" class="w3-btn w3-large w3-white w3-hover-red w3-round-small">Yes</button>
                </form>
            </div>
        </div>
    </div>

    <?php include 'navbar.php' ?>

    <?php if (isset($error)) { ?>
        <div class="message w3-red w3-padding w3-round w3-border w3-border-pink"><?php echo $error ?></div><br />
        <?php include('linkbar.php') ?>
        <?php exit; ?>
    <?php } ?>

    <?php if (isset($message)) { ?>
        <div class="message w3-padding w3-round w3-border w3-border-grey w3-light-grey"><?php echo $message ?></div><br />
    <?php } ?>

    <?php if ($loggedin) { ?>
        <form id="downvote" action="/ajax/build" method="post"><input type="hidden" value="<?php echo $model_id ?>" name="model_id"></form>
        <form id="upvote" action="/ajax/build" method="post"><input type="hidden" value="<?php echo $model_id ?>" name="model_id"></form>
    <?php } ?>

    <main id="wrapper">
        <div id="ajax-error" class="w3-col m9 w3-bottom w3-red w3-card-2 w3-padding w3-margin-bottom w3-round w3-border w3-border-pink"></div>
        <div id="ajax-success" class="w3-col m9 w3-bottom w3-light-grey w3-card-2 w3-padding w3-margin-bottom w3-round w3-border w3-border-grey"></div>

        <figure class="model-screenshot">
            <iframe id="model-embed" src="/viewer.html?model=<?php echo urlencode($model_id) ?>" class="w3-border w3-border-grey w3-card-2"></iframe>

            <figcaption itemid="<?= $pageCanonical ?>" itemscope itemtype="https://schema.org/SocialMediaPosting" data-testid="description" class="gr8-theme w3-light-grey w3-card-2 w3-border w3-border-grey w3-padding" style="width: 65%">
                <header>
                    <h3 itemprop="headline" class="creation-page-title" id="name"><?php echo $data['name'] ?></h3>

                    <div id="actions" class="w3-right">
                        <?php if ($data['voted'] === true) { ?>
                            <div class="tooltip" id="data-unlike-creation">
                                <span class="w3-tag w3-blue tooltiptext">Unfavorite this creation</span>
                                <button class="unlike-creation w3-btn w3-red w3-hover-opacity w3-padding-small w3-border w3-border-pink"><span class="fa fa-star" aria-hidden="true"></span>
                                    <span class="text">Unfavorite (<?php echo $data['likes'] ?>)</span>
                                </button>
                            </div>
                        <?php } else { ?>
                            <div class="tooltip" id="data-like-creation">
                                <span class="w3-tag w3-blue tooltiptext">Favorite this creation to support it and the creator</span>
                                <button class="like-creation w3-btn w3-yellow w3-hover-opacity w3-padding-small w3-border w3-border-orange"><span class="fa fa-star-o" aria-hidden="true"></span>
                                    <span class="text">Favorite (<?php echo $data['likes'] ?>)</span>
                                </button>
                            </div>
                        <?php } ?>

                        <div class="w3-dropdown-click" style="z-index: 999;">
                            <div class="tooltip">
                                <span class="w3-tag w3-blue tooltiptext"><?php if ($data['is_subbed']) { ?> Unsubscribe to cancel notifications out for this creation <?php } else { ?> Subscribe to get notifications for this creation <?php }?></span>
                                <button onclick="dropdown('dropdown-subscribe')" class="w3-btn creation-subscribe <?php if ($data['is_subbed']) { ?> w3-red w3-border w3-border-pink <?php } else { ?> w3-yellow w3-border w3-border-orange <?php } ?> w3-hover-opacity w3-padding-small"><span class="fa <?php if ($data['is_subbed']) { ?> fa-plus-square <?php } else { ?> fa-plus-square-o <?php } ?>"></span>
                                    <span class="text"><?php if ($data['is_subbed']) { ?> Unsubscribe <?php } else { ?> Subscribe <?php } ?></span>
                                </button>
                            </div>
                            <div id="dropdown-subscribe" class="w3-dropdown-content w3-bar-block w3-border" style="z-index: 999;">
                                <a class="<?php if ($data['is_subbed_comment']) { ?> creation-comment-unsubscribe w3-red <?php } else { ?> creation-comment-subscribe w3-yellow <?php } ?> w3-bar-item w3-btn w3-hover-blue w3-border"><?php if ($data['is_subbed_comment']) { ?> Unsubscribe from <?php } else { ?> Subscribe to <?php } ?> comments</a>
                                <a class="<?php if ($data['is_subbed_fav']) { ?> creation-fav-unsubscribe w3-red <?php } else { ?> creation-fav-subscribe w3-yellow <?php } ?> w3-bar-item w3-btn w3-hover-blue w3-border"><?php if ($data['is_subbed_fav']) { ?> Unsubscribe from <?php } else { ?> Subscribe to <?php } ?> favorites</a>
                            </div>
                        </div>

                        <?php if($data['is_owner']) {?>
                            <div class="tooltip" id="data-edit-model">
                                <span class="w3-tag w3-blue tooltiptext">Edit the details of this Creation</span>
                                <a href="/acc/creations?edit=<?= $model_id ?>">
                                    <button name="edit" class="w3-btn w3-blue w3-hover-opacity w3-padding-small w3-border w3-border-indigo" />
                                        <i class="fa fa-pencil" aria-hidden="true"></i> Edit
                                    </button>
                                </a>
                            </div>
                        <?php } ?>

                        <?php if ($data['can_edit']) { ?>
                            <div class="tooltip" id="data-edit-model">
                                <span class="w3-tag w3-blue tooltiptext">Edit this Creation in the Modeler</span>
                                <a href="/modeler?creId=<?= $model_id ?>">
                                    <button name="edit" class="w3-btn w3-blue w3-hover-opacity w3-padding-small w3-border w3-border-indigo" />
                                        <i class="fa fa-cubes" aria-hidden="true"></i> Open in Modeler
                                    </button>
                                </a>
                            </div>
                        <?php } ?>

                        <?php if ($is_admin) { ?>
                            <span class="w3-large"> | </span>

                            <div class="tooltip" id="data-delete-model">
                                <span class="w3-tag w3-blue tooltiptext"><?php echo $data['is_removed'] ? 'Restore' : 'Remove'; ?> this creation as an admin</span>
                                <button onclick='document.getElementById("delete-model").style.display="block"' name="delete" class="w3-btn w3-red w3-hover-opacity w3-padding-small w3-border w3-border-pink" />
                                <i class="fa fa-trash" aria-hidden="true"></i> <?php echo $data['is_removed'] ? 'Restore' : 'Remove'; ?>
                                </button>
                            </div>

                            <div class="tooltip" id="data-feature-creation">
                                <span class="w3-tag w3-blue tooltiptext"><?= $data['is_featured'] ? 'Unfeature' : 'Feature' ?> this Creation</span>
                                <button class="feature-creation w3-btn w3-yellow w3-hover-opacity w3-padding-small w3-border w3-border-orange">
                                    <i class="fa fa-certificate" aria-hidden="true"></i>
                                    <span class="text"><?= $data['is_featured'] ? 'Unfeature' : 'Feature' ?></span>
                                </button>
                            </div>
                        <?php } else { ?>
                            <div class="tooltip" id="data-report-model">
                                <span class="w3-tag w3-blue tooltiptext">Report this creation to moderators</span>
                                <button data-id="<?= $model_id ?>" id="report-creation-button"  name="flag" class="w3-btn w3-red w3-hover-opacity w3-padding-small w3-border w3-border-pink" />
                                <i class="fa fa-flag" aria-hidden="true"></i> Report
                                </button>
                            </div>
                        <?php } ?>
                    </div>

                    <p class="creation-page-meta" id="stats">
                        <span title="<?php echo $data['date'] ?>">Published <?php echo time_ago($data['date']) ?> <meta itemprop="datePublished" content="<?= $data['date'] ?>" /></span> • <span><?php echo $data['views'] ?> views</span>
                    </p>

                    <?php if($data['user']['exists']) { ?>
                        <p class="creation-page-meta">By 
                            <b class="meta-author" itemprop="author" itemscope itemtype="https://schema.org/Person">
                                <meta itemprop="name" content="<?php echo $data['user']['name'] ?>" />
                                <a itemprop="url" id="user-link" class="<?php echo $data['user']['admin'] === true ? 'w3-text-red w3-hover-text-yellow' : ''; ?>" href="/@<?= urlencode($data['user']['name'])?>"><i class="fa fa-at" aria-hidden="true"></i><?php echo $data['user']['name'] ?></a>
                                <span class="badges">
                                    <?php echo $data['user']['admin'] ? "<i class='fa fa-shield' title='This user is a moderator' aria-hidden='true'></i>" : null ?>
                                    <?php echo $data['user']['badge'] ? "<i class='fa fa-check-circle' title='This user has been verified as offical & trusted' aria-hidden='true'></i>" : null ?>
                                    <?php echo $data['user']['private'] ? "<i class='fa fa-lock' title='This profile has been privated. You can only view public contibutions if they follow you, or you follow them.' aria-hidden='true'></i>" : null ?>
                                </span>
                            </b>
                            • <span id="user-link-creations"><?php echo $data['user']['stats']['creations'] ?> creations</span>
                            • <span id="user-link-favorites"><?php echo $data['user']['stats']['favorites'] ?> favorites</span>
                        </p>
                    <?php } ?>
                </header><hr />

                <?php if (!empty($data['description_markdown'])) { ?>
                    <div itemprop="articleBody" id="description" title="<?= $data['description_raw'] ?>">
                        <?php echo $data['description_markdown'] ?>
                    </div>
                    <hr />
                <?php } ?>

                <?php if (!empty($data['tags'])) { ?>
                    <div id="tags" class="w3-medium">
                        <h4>Tags (<?= $data['tags_count'] ?>)</h4>
                        <?php foreach ($data['tags'] as $t) : ?>
                            <a itemprop="keywords" href="/tags/<?= urlencode($t['id']) ?>" class="w3-button w3-padding-small w3-hover-orange w3-light-grey w3-round w3-border w3-border-grey">
                                <?php echo htmlspecialchars($t['name']) ?>
                            </a>
                        <?php endforeach; ?>
                        </div>
                    <hr />
                <?php } ?>

                <div id="embed">
                    <h4>Embed 3d viewer</h4>
                    <p><textarea class="w3-input w3-round" readonly><?php echo $model_embed ?></textarea></p>
                </div>
                <hr />
            </figcaption>
        </figure>

        <div class="w3-container w3-margin">
            <?php if ($data['comments_enabled']) : ?>
                <?php if($loggedin && isset($current_user) && $current_user->verify_token === null) : ?>
                    <div id="comment-view-toggle" class="w3-col s12 w3-margin-bottom w3-bar">
                        <button class="edit w3-bar-item w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">Edit</button>
                        <button class="preview w3-bar-item w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">Preview</button>
                    </div>

                    <div id="comment-form" class="w3-half w3-row w3-display-container">
                        <div class="w3-left xw3-margin-right" id="comment-profile-picture">
                            <img class="w3-round w3-card-2" width="50px" height="50px" src="<?php echo $current_user->profile->picture_small ?>">
                        </div>

                        <div class="w3-hide-small w3-left xw3-margin-right">
                            <i class="w3-large w3-text-white fa fa-play fa-rotate-180"></i>
                        </div>

                        <div id="post" class="w3-threequarter">
                            <div class="w3-block">
                                <textarea name="comment-box" id="comment-box" class="w3-input w3-round w3-hover-shadow w3-border w3-border-blue" placeholder="Add a comment... (@username mentions someone, Markdown supported)" required></textarea>
                            </div>
                        </div>

                        <article class="comment-preview w3-rest gr8-theme w3-card-2 w3-padding-small w3-round w3-border w3-border-grey">
                            <header class="w3-padding-bottom">
                                <b class="username <?= $current_user->admin ? 'w3-text-red' : null ?>"><?= $current_user->username ?></b>
                            </header>

                            <span class="text"></span>
                        </article>

                        <div class="w3-col s12 w3-margin-top">
                            <button id="post-comment" type="submit" class="comment-button w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo">
                                <span id="comment-btn-text"><i class="fa fa-paper-plane-o" aria-hidden="true"></i> Post comment</span>
                            </button>

                            <button id="attach-image" data-feature="attach-image" data-file-selector=".attach-upload[data-type='comment'] input[name='imagefile']" data-textarea="#comment-box" class="comment-button w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">
                                <span id="attach-image-btn-text"><i class="fa fa-image" aria-hidden="true"></i> Add attachment</span>
                            </button>
                        </div>
                    </div>

                    <form class="attach-upload w3-hide" data-type="comment" method="post" action="">
                        <input type="file" name="imagefile">
                    </form>
                <?php elseif($loggedin && isset($current_user) && $current_user->verify_token !== null): ?>
                    <div class="gr8-theme w3-card-2 w3-light-grey w3-border w3-padding" style="width:65%">
                        <b>Verify your account to comment</b>
                        <p>An email was sent to your inbox. If you did not receive an email, contact us.</p>
                    </div><br />
                <?php elseif(!$loggedin): ?>
                    <div>
                        <a href="/acc/login" class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo"><i class="fa fa-paper-plane-o" aria-hidden="true"></i> Login to post comments</a>
                    </div>
                <?php endif; ?>
            <?php elseif(!$data['comments_enabled']) : ?>
                <div class="gr8-theme w3-card-2 w3-light-grey w3-border w3-padding" style="width:65%">
                    <b>Comments disabled</b>
                    <p>The commenting feature on this Creation is disabled.</p>
                </div><br />
            <?php endif; ?>
        </div>
    </main>

    <div id="data-comment-wrapper">
        <h4><span class="fa fa-comments-o" aria-hidden="true"></span> <span id="comment-count"><?php echo number_format($data['comments']) ?></span> comments</h4><hr />
		
		<?php
			$convo_subbed = comment_subscribers($model_id);
			if(!empty($convo_subbed) && !empty($convo_subbed['subbed'])) {
		?>
			<p>Involved in this conversation</p>

			<div id="user-conversation-wrapper">
				<?php
					foreach($convo_subbed['subbed'] as $subbed) {
						?>
						<span class="tooltip avatar">
							<span class="w3-blue tooltiptext"><?php echo $subbed['username'] ?></span>
							<a href="/@<?php echo urlencode(strtolower($subbed['username'])) ?>"><img src="<?php echo $subbed['picture'] ?>" class="w3-round w3-grey" width="25px" height="25px" alt="User Avatar" /></a>
						</span>
						<?php
					}
				?>
			</div>

        <?php
			}
		
        $focus_parent = (isset($_GET['parent'])) ? (int)$_GET['parent'] : null;
        $comment_data = fetch_comments($model_id, $_SESSION['csrf'], $focus_parent);

        if ($comment_data && is_array($comment_data)) {
            if(isset($comment_data['error'])) {
                echo $comment_data['error'];
            }

            if ($focus_parent) : ?>
                <p>You are viewing the replies of a comment.</p>
                <a href="?parent=0">Go back</a>
            <?php endif;

            function comment_tree(array $grouped_comments, int $parent_id, $depth = 0) {
                global $loggedin;

                foreach ($grouped_comments as $comment) {
                    if(!is_array($comment)) continue;

                    $indentation = $depth * 25;

                    if($depth > 10) {
                        ?>
                        <div class="comment w3-row w3-section" style="margin-left: <?= $indentation; ?>px;">
                            <a href="?parent=<?= $parent_id; ?>">More comments...</a>
                        </div>
                        <?php
                        break;
                    }
                    ?>
                    <div id="comment<?php echo $comment['id'] ?>" data-testid="<?php echo $comment['id'] ?>" data-level="<?php echo $depth ?>" data-parent="<?php echo $comment['parent'] ?>" class="comment w3-row w3-section" style="margin-left: <?php echo $indentation; ?>px;">
                        <?php if(!empty($comment['message'])) : ?>
                            <p class="comment-error w3-text-grey"><?php echo $comment['message'] ?></p>
                        <?php endif; ?>

                        <?php if($comment['success'] === true) : ?>
                            <div class="w3-col comment-profile-picture">
                                <img class="w3-bar-item w3-round w3-card-2 w3-grey" loading="lazy" width="50" height="50" src="<?php echo $comment['user']['picture'] ?? '/img/no_image.png' ?>">
                            </div>

                            <div data-testid="gr8-comment-divider" class="comment-divider w3-hide-small w3-col">
                                <i class="w3-large w3-text-white fa fa-play fa-rotate-180"></i>
                            </div>

                            <div class="comment-username w3-hide w3-col" style="width: <?php echo max(40, 60 - ($depth * 2)); ?>%;">
                                <span class="<?php echo $comment['votes'] >= 100 ? 'w3-orange' : 'gr8-theme w3-light-grey' ?> w3-card-2 w3-padding-small w3-round w3-border w3-border-grey">
                                    <b class="username <?php echo $comment['user']['admin'] ? 'w3-text-red' : null ?>"><?php echo $comment['user']['name'] ?></b>
                                    <time class="date" title="<?php echo $comment['date'] ?>" datetime="<?php echo $comment['date'] ?>"><?php echo $comment['date'] ?></time>
                                    <time class="edited-at" title="<?php echo $comment['edited_at'] ?>" datetime="<?php echo $comment['edited_at'] ?>"><?php echo !empty($comment['edited_at']) ? '(edited)' : null ?></time>
                                </span>
                            </div>

                            <div class="comment-body w3-col" style="width: <?php echo max(40, 60 - ($depth * 2)); ?>%;">
                                <article class="<?php echo $comment['votes'] >= 100 ? 'w3-orange' : 'gr8-theme w3-light-grey' ?> w3-card-2 w3-padding-small w3-round w3-border w3-border-grey">
                                    <header class="w3-padding-bottom">
                                        <b class="username <?php echo $comment['user']['admin'] ? 'w3-text-red' : null ?>">
                                            <a href="/@<?php echo urlencode($comment['user']['name']) ?>" class="user-mention" data-userid="<?php echo $comment['user']['id'] ?>">
                                                <?php echo $comment['user']['name'] ?>
                                            </a>
                                        </b>

                                        <span class="badges">
                                            <?php echo $comment['user']['admin'] ? "<i class='admin fa fa-shield' title='This user is a moderator' aria-hidden='true'></i>" : null ?>
                                            <?php echo $comment['user']['verified'] ? "<i class='verified fa fa-check-circle' title='This user has been verified as offical &amp; trusted' aria-hidden='true'></i>" : null ?>
                                            <?php echo $comment['user']['private'] ? "<i class='private fa fa-lock' title='This profile has been privated. You can only view public contibutions if they follow you, or you follow them.' aria-hidden='true'></i>" : null ?>
                                        </span>

                                        <span class="w3-mobile w3-right">
                                            <?php echo ($comment['user']['is_op'] ?? false) ? '<b class="is-op" title="Original Poster">OP</b> - ' : '' ?>
                                            <time class="date" title="<?php echo $comment['date'] ?>" datetime="<?php echo $comment['date'] ?>"><?php echo $comment['date'] ?></time>
                                            <time class="edited-at" title="<?php echo $comment['edited_at'] ?>" datetime="<?php echo $comment['edited_at'] ?>"><?php echo $comment['edited_at'] ? '(edited)' : null ?></time> -
                                            <span class="votes"><span class="count"><?php echo $comment['votes'] ?></span> favorites</span>
                                        </span>
                                    </header>

                                    <?php if(!empty($comment['is_hidden'])) { ?>
                                        <p class="comment-error w3-text-grey"><i>This comment has been removed</i></p>
                                    <?php } ?>

                                    <div class="text">
                                        <?php echo $comment['comment_md'] ?? '[deleted]' ?>
                                    </div>

                                    <?php if ($loggedin && $comment['actions']['edit']) { ?>
                                        <form class="edit w3-hide">
                                            <textarea class="edit-textarea"><?php echo $comment['comment_og'] ?></textarea><br />
                                            <button class="save-btn w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo">Save</button>
                                            <button class="cancel-btn w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">Cancel</button>
                                        </form>
                                    <?php } ?>

                                    <?php if($loggedin) { ?>
                                        <?php if ($comment['voted'] === false) { ?>
                                            <div class="tooltip">
                                                <span class="w3-blue tooltiptext">Favorite Comment</span>
                                                <button <?php echo !$comment['actions']['fav'] ? 'disabled' : null ?> data-id="<?php echo $comment['id'] ?>" class="upvote-btn fa fa-star-o w3-btn w3-yellow w3-hover-opacity w3-round w3-padding-small"></button>
                                            </div>
                                        <?php } elseif ($comment['voted'] === true) { ?>
                                            <div class="tooltip">
                                                <span class="w3-blue tooltiptext">Unfavorite Comment</span>
                                                <button <?php echo !$comment['actions']['fav'] ? 'disabled' : null ?> data-id="<?php echo $comment['id'] ?>" class="downvote-btn fa fa-star w3-btn w3-pink w3-hover-opacity w3-round w3-padding-small"></button>
                                            </div>
                                        <?php } ?>

                                        <div class="w3-right">
                                            <span id="user-conversation-wrapper">
                                                <?php
                                                    foreach($comment['conversation_subbed'] as $subbed) {
                                                        ?>
                                                        <span class="tooltip avatar">
                                                            <span class="w3-blue tooltiptext"><?php echo $subbed['username'] ?></span>
                                                            <a href="/@<?php echo urlencode($subbed['username']) ?>"><img src="<?php echo $subbed['picture'] ?>" class="w3-circle w3-grey" width="25px" height="25px" alt="User Avatar" /></a>
                                                        </span>
                                                        <?php
                                                    }
                                                ?>
                                            </span>

                                            <?php if($comment['actions']['reply']) { ?>
                                                <div class="tooltip">
                                                    <span class="w3-blue tooltiptext">Reply to this comment</span>
                                                    <button data-id="<?php echo $comment['id'] ?>" class="reply-btn fa fa-reply w3-btn w3-blue w3-hover-opacity w3-round w3-padding-small"></button>
                                                </div>
                                            <?php } ?>

                                            <?php if($comment['actions']['edit']) { ?>
                                                <div class="tooltip">
                                                    <span class="w3-blue tooltiptext">Edit this comment</span>
                                                    <button data-id="<?php echo $comment['id'] ?>" class="edit-btn fa fa-pencil w3-btn w3-blue w3-hover-opacity w3-round w3-padding-small"></button>
                                                </div>
                                            <?php } ?>

                                            <?php if($comment['actions']['report']) { ?>
                                                <div class="tooltip" id="data-report-comment">
                                                    <span class="w3-blue tooltiptext">Report this comment to moderators</span>
                                                    <button data-id="<?php echo $comment['id'] ?>" id="report-comment-button" name="flag-comment" class="fa fa-flag w3-btn w3-red w3-hover-opacity w3-padding-small w3-round"></button>
                                                </div>
                                            <?php } ?>

                                            <?php if($comment['actions']['remove']) { ?>
                                                <div class="tooltip" id="data-delete-comment">
                                                    <span class="w3-blue tooltiptext"><?php echo ($comment['is_hidden'] ?? false) ? 'Restore' : 'Remove'; ?> this comment</span>
                                                    <button data-id="<?php echo $comment['id'] ?>" id="delete-comment-button" name="delete-comment" class="fa fa-trash w3-btn w3-red w3-hover-opacity w3-padding-small w3-round"></button>
                                                </div>
                                            <?php } ?>
                                        </div>
                                    <?php } ?>
                                </article>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php
					if(!empty($comment['children'])) {
						comment_tree($comment['children'], $comment['id'], $depth + 1);
					}
                }
            }

			comment_tree($comment_data, ($focus_parent ?? 0), 0);
        }
        ?>

        <template id="reply-box">
            <div id="reply-form-container-" class="w3-margin reply-form-box">
                <form data-type="reply" class="attach-upload w3-hide" method="post" action="">
                    <input type="file" name="imagefile">
                </form>

                <div class="w3-right w3-threequarter">
                    <textarea name="reply-box" id="reply-box-" class="reply-box attach-container w3-input w3-round w3-border w3-border-blue w3-hover-shadow" placeholder="Add a reply... (@username mentions someone, Markdown supported)" rows="2"></textarea>

                    <span class="w3-right">
                        <button data-parent="" class="post-reply w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo">
                            <span class="btn-text"><i class="fa fa-reply" aria-hidden="true"></i> Post reply</span>
                        </button>

                        <button data-feature="attach-image" data-file-selector=".attach-upload[data-type='reply'] input[name='imagefile']" data-textarea=".reply-box" class="reply-attach-image attach-btn w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">
                            <span class="btn-text"><i class="fa fa-image" aria-hidden="true"></i> Add attachment</span>
                        </button>
                    </span>
                </div>
            </div>
        </template>

        <template id="comment-formatting-toolbar">
            <div class="formatting-toolbar w3-bar w3-margin-top w3-light-grey w3-round w3-padding w3-border w3-border-grey">
                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="bold" title="Bold">
                    <i class="fa fa-bold" aria-hidden="true"></i>
                </button>

                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="italic" title="Italic">
                    <i class="fa fa-italic" aria-hidden="true"></i>
                </button>

                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="del" title="Strikethrough">
                    <i class="fa fa-strikethrough" aria-hidden="true"></i>
                </button>

                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="url" title="Hyperlink">
                    <i class="fa fa-globe" aria-hidden="true"></i>
                </button>

                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="img" title="Image">
                    <i class="fa fa-picture-o" aria-hidden="true"></i>
                </button>

                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="head1" title="Header size 1">
                    <i class="fa fa-header" aria-hidden="true">1</i>
                </button>

                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="head2" title="Header size 2">
                    <i class="fa fa-header" aria-hidden="true">2</i>
                </button>

                <button class="w3-bar-item w3-btn w3-white w3-hover-opacity w3-padding-small w3-border w3-border-grey" data-format="head3" title="Header size 3">
                    <i class="fa fa-header" aria-hidden="true">3</i>
                </button>
            </div>
        </template>

        <template id="comment-template">
            <div id="comment" data-testid="" class="comment w3-row w3-section">
                <div class="comment-profile-picture w3-col">
                    <img class="w3-bar-item w3-round w3-card-2 w3-grey" width="50" height="50" src="/img/no_image.png">
                </div>

                <div data-testid="gr8-comment-divider" class="comment-divider w3-hide-small w3-col">
                    <i class="w3-large w3-text-white fa fa-play fa-rotate-180"></i>
                </div>

                <div class="comment-body w3-col" style="width: 60%;">
                    <article class="gr8-theme w3-card-2 w3-light-grey w3-padding-small w3-round w3-border w3-border-grey w3-text-black">
                        <header class="w3-padding-bottom">
                            <b class="username">
                                <a class="comment-user" href="/@"></a>
                            </b>

                            <span class="badges">
                                <i class="w3-hide admin fa fa-shield" title="This user is a moderator" aria-hidden="true"></i>
                                <i class="w3-hide verified fa fa-check-circle" title="This user has been verified as offical &amp; trusted" aria-hidden="true"></i>
                                <i class="w3-hide private fa fa-lock" title="This profile has been privated. You can only view public contibutions if they follow you, or you follow them." aria-hidden="true"></i>
                            </span>

                            <span class="w3-mobile w3-right">
                                <span class="is-op" title="Original Poster"></span>
                                <span class="date"></span> -
                                <span class="votes"><span class="count">0</span> favorites</span>
                            </span>
                        </header>

                        <div class="text"></div>

                        <form class="edit w3-hide">
                            <textarea class="edit-textarea"></textarea><br />
                            <button class="save-btn w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo">Save</button>
                            <button class="cancel-btn w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">Cancel</button>
                        </form>

                        <div class="tooltip">
                            <span class="w3-blue tooltiptext">Favorite Comment</span>
                            <button class="upvote-btn fa fa-star-o w3-btn w3-yellow w3-hover-opacity w3-round w3-padding-small"></button>
                        </div>

                        <div class="w3-right">
                            <div class="tooltip">
                                <span class="w3-blue tooltiptext">Reply to this comment</span>
                                <button data-id="" class="reply-btn fa fa-reply w3-btn w3-blue w3-hover-opacity w3-round w3-padding-small"></button>
                            </div>

                            <div class="tooltip">
                                <span class="w3-blue tooltiptext">Edit this comment</span>
                                <button data-id="" class="edit-btn fa fa-pencil w3-btn w3-blue w3-hover-opacity w3-round w3-padding-small"></button>
                            </div>

                            <div class="tooltip" id="data-report-comment">
                                <span class="w3-blue tooltiptext">Remove this comment</span>
                                <button id="delete-comment-button" name="delete-comment" class="fa fa-trash w3-btn w3-red w3-hover-opacity w3-padding-small w3-round"></button>
                            </div>
                        </div>
                    </article>
                </div>
            </div>
        </template>
    </div>

<?php
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php';
?>