/**
 * Editor UI of the block "Flipbook". Plain script without a build step; the frontend is
 * rendered on the server (render_callback), so the block saves no markup.
 */
(function (wp) {
    'use strict';

    var el = wp.element.createElement;
    var __ = wp.i18n.__;
    var be = wp.blockEditor;
    var c = wp.components;

    function Preview(props) {
        var media = wp.data.useSelect(function (select) {
            return props.id ? select('core').getMedia(props.id) : null;
        }, [props.id]);
        // The raw title: the rendered one contains HTML entities (&#8211;, &#038; …).
        var name = media ? (media.title && media.title.raw) || media.source_url : '…';

        return el('div', {
            style: {
                display: 'flex', alignItems: 'center', gap: '16px', padding: '24px',
                background: '#f4f4f5', borderRadius: '16px', color: '#18181b'
            }
        },
            el(c.Dashicon, { icon: 'book', size: 32 }),
            el('div', { style: { flex: 1 } },
                el('strong', null, props.title || name),
                el('div', { style: { opacity: 0.7, fontSize: '13px' } },
                    __('Flipbook – the page-flip view is shown on the website.', 'mindtwo-flipbook'))
            ),
            el(be.MediaUploadCheck, null,
                el(be.MediaUpload, {
                    allowedTypes: ['application/pdf'],
                    value: props.id,
                    onSelect: props.onSelect,
                    render: function (o) {
                        // Not "Replace PDF": the media box action overwrites the file site-wide.
                        return el(c.Button, { variant: 'secondary', onClick: o.open }, __('Select another PDF', 'mindtwo-flipbook'));
                    }
                })
            )
        );
    }

    wp.blocks.registerBlockType('mindtwo/flipbook', {
        edit: function (props) {
            var a = props.attributes;
            var blockProps = be.useBlockProps();
            var onSelect = function (media) { props.setAttributes({ id: media.id }); };

            var inspector = el(be.InspectorControls, null,
                el(c.PanelBody, { title: __('Settings', 'mindtwo-flipbook') },
                    el(c.TextControl, {
                        label: __('Title', 'mindtwo-flipbook'),
                        help: __('Optional, shown above the flipbook. Empty = title of the PDF.', 'mindtwo-flipbook'),
                        value: a.title,
                        onChange: function (v) { props.setAttributes({ title: v }); },
                        __nextHasNoMarginBottom: true
                    }),
                    el(c.ToggleControl, {
                        label: __('Offer PDF download', 'mindtwo-flipbook'),
                        help: __('Recommended: the download is the accessible alternative to the flipbook.', 'mindtwo-flipbook'),
                        checked: a.download,
                        onChange: function (v) { props.setAttributes({ download: v }); },
                        __nextHasNoMarginBottom: true
                    })
                )
            );

            if (!a.id) {
                return el('div', blockProps, inspector,
                    el(be.MediaPlaceholder, {
                        icon: 'book',
                        labels: {
                            title: __('Flipbook', 'mindtwo-flipbook'),
                            instructions: __('Upload a PDF or select one from the media library. The flipbook is created automatically.', 'mindtwo-flipbook')
                        },
                        accept: 'application/pdf',
                        allowedTypes: ['application/pdf'],
                        onSelect: onSelect
                    })
                );
            }

            return el('div', blockProps, inspector, el(Preview, { id: a.id, title: a.title, onSelect: onSelect }));
        },
        save: function () {
            return null;
        }
    });
})(window.wp);
