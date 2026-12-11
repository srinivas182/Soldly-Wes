/* SoldSolo Listings blocks: the same output as the shortcodes, previewed from the server. */
(function (wp) {
    var el = wp.element.createElement;
    var ServerSideRender = wp.serverSideRender;
    var blocks = [
        ['listings', 'SoldSolo: listings for sale'],
        ['sold', 'SoldSolo: recently sold'],
        ['team', 'SoldSolo: our team'],
        ['enquiry', 'SoldSolo: enquiry form'],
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
