/* Runs in <head> before paint so animated elements start hidden instead of flashing. */
(function () {
    var root = document.documentElement;
    root.classList.add('js');
    // If app.js never starts (blocked or failed), show everything rather than a blank page.
    setTimeout(function () {
        if (!window.VESA_READY) {
            root.classList.remove('js');
        }
    }, 3500);
})();
