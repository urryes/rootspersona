/**
 * Rootspersona SVG Frontend JavaScript
 * Provides interactive features: zoom, pan, clickable nodes
 */

(function($) {
    'use strict';

    var RootspersonaSVG = {
        init: function() {
            this.initContainers();
            this.initAJAX();
        },

        initContainers: function() {
            var self = this;
            $('.rootspersona-svg-container').each(function() {
                var $container = $(this);
                if (!$container.hasClass('rootspersona-svg-loaded')) {
                    return; // Will be loaded via AJAX
                }
                self.initInteractive($container);
            });
        },

        initInteractive: function($container) {
            var $svg = $container.find('svg.rootspersona-svg-tree');
            if ($svg.length === 0) {
                return;
            }

            // Add interactive wrapper
            if (!$container.hasClass('rp-svg-interactive')) {
                $container.addClass('rp-svg-interactive');
                this.addControls($container);
            }

            // Initialize zoom and pan
            this.initZoomPan($svg);

            // Make nodes clickable
            this.initClickableNodes($svg);
        },

        addControls: function($container) {
            var controls = '<div class="rp-svg-controls">' +
                '<button class="rp-zoom-in" title="Zoom In">+</button>' +
                '<button class="rp-zoom-out" title="Zoom Out">−</button>' +
                '<button class="rp-reset-zoom" title="Reset Zoom">⌂</button>' +
                '<button class="rp-fit-screen" title="Fit to Screen">⤢</button>' +
                '</div>';
            $container.prepend(controls);
        },

        initZoomPan: function($svg) {
            var self = this;
            var scale = 1;
            var translateX = 0;
            var translateY = 0;
            var isDragging = false;
            var startX, startY, startTranslateX, startTranslateY;

            // Get viewBox
            var viewBox = $svg.attr('viewBox');
            if (!viewBox) {
                return;
            }
            var vbParts = viewBox.split(' ');
            var vbWidth = parseFloat(vbParts[2]);
            var vbHeight = parseFloat(vbParts[3]);

            // Apply transform
            function applyTransform() {
                $svg.find('g').first().attr('transform', 
                    'translate(' + translateX + ',' + translateY + ') scale(' + scale + ')');
            }

            // Zoom in
            $('.rp-zoom-in').on('click', function() {
                scale = Math.min(scale * 1.2, 5);
                applyTransform();
            });

            // Zoom out
            $('.rp-zoom-out').on('click', function() {
                scale = Math.max(scale / 1.2, 0.1);
                applyTransform();
            });

            // Reset zoom
            $('.rp-reset-zoom').on('click', function() {
                scale = 1;
                translateX = 0;
                translateY = 0;
                applyTransform();
            });

            // Fit to screen
            $('.rp-fit-screen').on('click', function() {
                var container = $svg.parent();
                var containerWidth = container.width();
                var containerHeight = container.height();
                
                var scaleX = containerWidth / vbWidth;
                var scaleY = containerHeight / vbHeight;
                scale = Math.min(scaleX, scaleY) * 0.9; // 90% to add padding
                
                translateX = (containerWidth - vbWidth * scale) / 2 / scale;
                translateY = (containerHeight - vbHeight * scale) / 2 / scale;
                
                applyTransform();
            });

            // Mouse wheel zoom
            $svg.on('wheel', function(e) {
                e.preventDefault();
                var delta = e.originalEvent.deltaY > 0 ? 0.9 : 1.1;
                scale = Math.max(0.1, Math.min(5, scale * delta));
                applyTransform();
            });

            // Pan with mouse drag
            $svg.on('mousedown', function(e) {
                if (e.button === 0) { // Left mouse button
                    isDragging = true;
                    startX = e.clientX;
                    startY = e.clientY;
                    startTranslateX = translateX;
                    startTranslateY = translateY;
                    $svg.css('cursor', 'grabbing');
                }
            });

            $(document).on('mousemove', function(e) {
                if (isDragging) {
                    var dx = (e.clientX - startX) / scale;
                    var dy = (e.clientY - startY) / scale;
                    translateX = startTranslateX + dx;
                    translateY = startTranslateY + dy;
                    applyTransform();
                }
            });

            $(document).on('mouseup', function() {
                if (isDragging) {
                    isDragging = false;
                    $svg.css('cursor', '');
                }
            });

            // Touch support for mobile
            var touchStartDistance = 0;
            var touchStartScale = 1;

            $svg.on('touchstart', function(e) {
                if (e.originalEvent.touches.length === 1) {
                    // Single touch - pan
                    var touch = e.originalEvent.touches[0];
                    startX = touch.clientX;
                    startY = touch.clientY;
                    startTranslateX = translateX;
                    startTranslateY = translateY;
                    isDragging = true;
                } else if (e.originalEvent.touches.length === 2) {
                    // Two touches - pinch zoom
                    var touch1 = e.originalEvent.touches[0];
                    var touch2 = e.originalEvent.touches[1];
                    touchStartDistance = Math.sqrt(
                        Math.pow(touch2.clientX - touch1.clientX, 2) +
                        Math.pow(touch2.clientY - touch1.clientY, 2)
                    );
                    touchStartScale = scale;
                    isDragging = false;
                }
            });

            $svg.on('touchmove', function(e) {
                e.preventDefault();
                if (e.originalEvent.touches.length === 1 && isDragging) {
                    // Pan
                    var touch = e.originalEvent.touches[0];
                    var dx = (touch.clientX - startX) / scale;
                    var dy = (touch.clientY - startY) / scale;
                    translateX = startTranslateX + dx;
                    translateY = startTranslateY + dy;
                    applyTransform();
                } else if (e.originalEvent.touches.length === 2) {
                    // Pinch zoom
                    var touch1 = e.originalEvent.touches[0];
                    var touch2 = e.originalEvent.touches[1];
                    var distance = Math.sqrt(
                        Math.pow(touch2.clientX - touch1.clientX, 2) +
                        Math.pow(touch2.clientY - touch1.clientY, 2)
                    );
                    scale = Math.max(0.1, Math.min(5, touchStartScale * (distance / touchStartDistance)));
                    applyTransform();
                }
            });

            $svg.on('touchend', function() {
                isDragging = false;
            });
        },

        initClickableNodes: function($svg) {
            var self = this;
            $svg.find('.rp-tree-node').each(function() {
                var $node = $(this);
                var permalink = $node.attr('data-permalink');
                
                if (permalink) {
                    $node.css('cursor', 'pointer');
                    
                    // Add hover effect
                    $node.on('mouseenter', function() {
                        $(this).find('rect').first().attr('stroke-width', '2');
                    });
                    
                    $node.on('mouseleave', function() {
                        $(this).find('rect').first().attr('stroke-width', '1');
                    });
                    
                    // Click handler
                    $node.on('click', function(e) {
                        e.preventDefault();
                        if (permalink) {
                            window.location.href = permalink;
                        }
                    });
                }
            });

            // Highlight connections on hover
            $svg.find('.rp-tree-node').on('mouseenter', function() {
                var personId = $(this).attr('data-person-id');
                if (personId) {
                    $svg.find('.rp-tree-line').each(function() {
                        var $line = $(this);
                        var fromId = $line.attr('data-from');
                        var toId = $line.attr('data-to');
                        if (fromId === personId || toId === personId) {
                            $line.addClass('rp-line-highlight');
                        }
                    });
                }
            });

            $svg.find('.rp-tree-node').on('mouseleave', function() {
                $svg.find('.rp-line-highlight').removeClass('rp-line-highlight');
            });
        },

        initAJAX: function() {
            var self = this;
            $('.rootspersona-svg-container:not(.rootspersona-svg-loaded)').each(function() {
                var $container = $(this);
                var personId = $container.attr('data-person-id');
                var batchId = $container.attr('data-batch-id');
                var options = $container.attr('data-options');
                var nonce = $container.attr('data-nonce');

                if (!personId || !batchId) {
                    return;
                }

                // Load tree via AJAX
                $.ajax({
                    url: rootspersonaSvgAjax.ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'rootspersona_load_svg_tree',
                        person_id: personId,
                        batch_id: batchId,
                        options: options,
                        nonce: nonce
                    },
                    success: function(response) {
                        if (response.success && response.data.svg) {
                            $container.html(response.data.svg);
                            $container.addClass('rootspersona-svg-loaded');
                            self.initInteractive($container);
                        } else {
                            $container.html('<p class="rootspersona-svg-error">' + 
                                (response.data && response.data.message ? response.data.message : 'Error loading tree') + 
                                '</p>');
                        }
                    },
                    error: function() {
                        $container.html('<p class="rootspersona-svg-error">Network error loading tree</p>');
                    }
                });
            });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        RootspersonaSVG.init();
    });

})(jQuery);

