(function () {
    $(document).ready(function() {
        var urlParams = new URLSearchParams(window.location.search);
        var page = urlParams.get('p');

        window.updateTab = function(tab) {
            var button = document.querySelector('[data-testid=' + tab + ']');
            openTab(tab, button);
            urlParams.set('p', tab);
            window.history.pushState({}, '', window.location.pathname + '?' + urlParams);
        }

        if(page === null) {
            updateTab('followingtab');
        } else {
            updateTab(page);
        }
    });
})();