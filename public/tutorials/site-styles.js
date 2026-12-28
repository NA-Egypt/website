/*
 * Loads the site's current stylesheets into a tutorial page.
 *
 * Built file names change with every asset build, so they are looked up in the
 * manifest instead of being written into the page. This runs synchronously in
 * <head> so the page never shows unstyled.
 */
(function () {
    var request = new XMLHttpRequest();
    request.open('GET', '/build/manifest.json', false);
    request.setRequestHeader('Cache-Control', 'no-cache');

    try {
        request.send();
        var manifest = JSON.parse(request.responseText);
        var script = manifest['resources/js/app.js'] || {};
        var files = [];

        (script.imports || []).forEach(function (key) {
            files = files.concat((manifest[key] && manifest[key].css) || []);
        });
        files = files.concat(script.css || [], manifest['resources/css/app.css'].file);

        files.filter(function (file, i) { return files.indexOf(file) === i; }).forEach(function (file) {
            document.write('<link rel="stylesheet" href="/build/' + file + '">');
        });
    } catch (error) {
        console.error('Tutorial styles could not be loaded', error);
    }
})();
