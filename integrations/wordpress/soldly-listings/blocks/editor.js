/* Soldly Listings blocks: the same output as the shortcodes, previewed from the server. */
(function (wp) {
    var el = wp.element.createElement;
    var ServerSideRender = wp.serverSideRender;
    var blocks = [
        ['listings', 'Soldly: listings for sale'],
        ['sold', 'Soldly: recently sold'],
        ['team', 'Soldly: our team'],
        ['enquiry', 'Soldly: enquiry form'],
    ];
    blocks.forEach(function (b) {
        wp.blocks.registerBlockType('soldly/' + b[0], {
            title: b[1],
            category: 'widgets',
            icon: 'admin-home',
            edit: function () {
                return el('div', wp.blockEditor.useBlockProps(), el(ServerSideRender, { block: 'soldly/' + b[0] }));
            },
            save: function () {
                return null;
            },
        });
    });
})(window.wp);
