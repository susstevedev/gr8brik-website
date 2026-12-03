    <nav id="navbar" class="w3-sidebar w3-bar-block w3-hide-small w3-large w3-card-2 w3-light-grey">
        <a href="/" class="w3-bar-item w3-button"><img src="/img/logo/192.png" alt="Logo" style="width: 25px; height: 25px; border-radius: 15px;">Gr8Brik <span class="w3-green w3-tag w3-round">BETA</span></a>
        <a href="/modeler" class="w3-bar-item w3-button"><i class="fa fa-cubes" aria-hidden="true"></i>Modeler</a>
        <a href="/list?sort=all" class="w3-bar-item w3-button"><i class="fa fa-building-o" aria-hidden="true"></i>Creations</a>
        <a href="/com" class="w3-bar-item w3-button"><i class="fa fa-commenting-o" aria-hidden="true"></i>Community</a>

        <?php if(APP_CONFIG['APP_FEATURES']['BLOG_ENABLE']) { ?>
            <a href="http://blog.gr8brik.rf.gd/" class="w3-bar-item w3-button" target="_blank"><i class="fa fa-pencil-square-o" aria-hidden="true"></i>Blog</a>
        <?php } ?>

        <div class="gr8-navbarsearch-parent">
            <a class="fa fa-search gr8-navbarsearch" id="search-button"></a>
            <input class="w3-input w3-border gr8-navbarsearch-input" type="text" id="search-input" placeholder="Search for...">
        </div><hr />

        <?php if(loggedin() && isset($current_user)) { ?>
            <div class='w3-dropdown-click w3-bar-block'>
                <button class='gr8-theme w3-button w3-bar-item' onclick="dropdown('dropdown-main-sidenav')">
                    <i class='fa fa-at' aria-hidden='true'></i> <?php echo htmlspecialchars($current_user->username ?? '') ?> <?php echo User::get_badges($current_user) ?> <i class='fa fa-angle-down w3-right' aria-hidden='true'></i>

                    <span class='w3-red w3-tag w3-round'>
                        <?php
                            require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/numbers.php';
                            $alert = $current_user->alert;
                            if ($alert > 0) {
                                echo ($alert <= 9) ? $alert : '9+';
                            }
                        ?>
                    </span>
                </button>

                <div id="dropdown-main-sidenav" class='gr8-theme w3-light-grey w3-card-2 w3-dropdown-content'>
                    <a href='/acc/index' class='w3-bar-item w3-button'>
                        <span><i class='fa fa-cog w3-padding-small' aria-hidden='true'></i>Account Settings</span>
                    </a>
                    
                    <a href="/@<?php echo urlencode($current_user->username ?? null) ?>" class='w3-bar-item w3-button'>
                        <span><i class='fa fa-user-o w3-padding-small' aria-hidden='true'></i>My Profile</span>
                    </a>

                    <a href='/acc/notifications' class='w3-bar-item w3-button'>
                        <span><i class='fa fa-bell-o w3-padding-small' aria-hidden='true'></i>Notifications <span class='w3-red w3-tag w3-round'><?php echo $alert > 0 ? Numbers::format($alert) : null; ?></span></span>
                    </a>
                    
                    <a href='/acc/creations' class='w3-bar-item w3-button'>
                        <span><i class='fa fa-th w3-padding-small' aria-hidden='true'></i>My Creations</span>
                    </a>
                    
                    <a href='/acc/following' class='w3-bar-item w3-button'>
                        <span><i class='fa fa-address-book-o w3-padding-small' aria-hidden='true'></i>Social</span>
                    </a>

                    <a href="/acc/messages" class="w3-bar-item w3-button">
                        <span><i class="fa fa-comments-o w3-padding-small" aria-hidden="true"></i>Direct Messages <span class="w3-blue w3-tag w3-round">NEW</span></span>
                    </a>

                    <a href='/acc/logins' class='w3-bar-item w3-button'>
                        <span><i class='fa fa-lock w3-padding-small' aria-hidden='true'></i>Sessions</span>
                    </a>
                    
                    <span class='logout w3-bar-item w3-button'>
                        <span><i class='fa fa-sign-out w3-padding-small' aria-hidden='true'></i>Logout</span>
                    </span>
                </div>
            </div>
        <?php } else { ?>
            <a href='/acc/login' class='w3-bar-item w3-button'><i class='fa fa-sign-in' aria-hidden='true'></i>Login</a>
            <a href='/acc/register' class='w3-bar-item w3-button'><i class='fa fa-user-plus' aria-hidden='true'></i>Register</a>
        <?php } ?>

        <hr /><div class="featured-builds" style="display: none;">
            <span class="w3-padding">Featured</span>
            <span class="gr8-build-count"></span><br />
        </div>
    </nav>

    <div id="mobilenav" class="w3-hide-large w3-hide-medium w3-light-grey gr8-theme w3-card-2 w3-show-small w3-bottom w3-padding w3-center" style="width: 100%; z-index: 1000;">
        <a href="/index"><span class="w3-padding-small"><img src="/img/logo/192.png" width="30px" height="30px" class="w3-round"></span></a>
        <a href="/modeler"><span class="fa fa-cubes w3-xlarge w3-padding-small"></span></a>
        <a href="/list"><span class="fa fa-building-o w3-xlarge w3-padding-small"></span></a>
        <a href="/com/"><span class="fa fa-commenting-o w3-xlarge w3-padding-small"></span></a>
        <a href="/acc/messages"><span class="fa fa-comments-o w3-xlarge w3-padding-small"></span></a>
        <?php if(APP_CONFIG['APP_FEATURES']['BLOG_ENABLE']) : ?>
            <a href="http://blog.gr8brik.rf.gd/index"><span class="fa fa-pencil-square-o w3-xlarge w3-padding-small"></span></a>
        <?php endif; ?>
        <a href="/acc/index"><span class="fa fa-user-o w3-xlarge w3-padding-small"></span></a>
    </div>

    <div class="w3-main gr8-main"><br />
        <span id="popup-wrapper-global"></span>

        <?php if(!isset($_COOKIE['hide_news'])) { ?>
            <div id="topbarNews" class="topbarNewsContainer w3-display-container w3-card-2 w3-light-grey w3-padding w3-round-small w3-border w3-border-grey w3-margin gr8-theme">
                <span id="hideTopbarNews" class="w3-display-topright w3-red w3-button">&times;</span>
                <b>Creation downloads</b>
                <p>We're removing direct downloading of Creations, due to how we're restructuring the Creation system internally. You will still be able to view and edit creations from Gr8Brik itself; and export creations from the Modeler.</p>
            </div>
        <?php } ?>

        <div id="modal-set-logout" class="w3-modal">
            <div class="w3-modal-content gr8-theme w3-card-2 w3-center w3-light-grey w3-animate-bottom">
                <div class="w3-container">
                    <span class="close w3-button w3-red w3-hover-white w3-padding w3-display-topright">&times;</span>
                    <form method='get' action='/acc/login.php'>
                        <h2>Are you sure you want to logout?</h2>
                        <input type="hidden" value="logout" name="status">
                        <span name="close" class="close w3-btn w3-large w3-white w3-hover-blue w3-round-small">No</span>
                        <input type="submit" value="Yes" class="w3-btn w3-large w3-white w3-hover-red w3-round-small">
                    </form>
                </div>
            </div>
        </div>