/**
 * Leaky Paywall Restriction Check
 *
 * Optimized replacement for leaky-paywall-cookie.js
 * Uses REST API instead of admin-ajax.php for better performance.
 *
 * @package Leaky Paywall
 * @since 4.23.0
 */

(function () {
	'use strict';

	var config = window.leaky_paywall_check_config || {};
	var STORAGE_KEY = 'lp_viewed_content';

	/**
	 * Dispatch a custom event for other plugins to listen to
	 *
	 * @param {string} eventName
	 * @param {Object} detail
	 */
	function dispatchPaywallEvent(eventName, detail) {
		var event = new CustomEvent(eventName, {
			detail: detail,
			bubbles: true,
			cancelable: true
		});

		document.dispatchEvent(event);
	}

	/**
	 * Get post ID from body classes
	 *
	 * @returns {number|null}
	 */
	function getPostIdFromBody() {
		var body = document.body;
		if (!body) {
			return null;
		}

		var classes = body.className.split(/\s+/);
		var postId = null;

		for (var i = 0; i < classes.length; i++) {
			var cls = classes[i];

			// Match postid-123 pattern
			if (cls.indexOf('postid-') === 0) {
				postId = parseInt(cls.substring(7), 10);
				if (postId > 0) {
					return postId;
				}
			}

			// Match page-id-123 pattern
			if (cls.indexOf('page-id-') === 0) {
				postId = parseInt(cls.substring(8), 10);
				if (postId > 0) {
					return postId;
				}
			}
		}

		return null;
	}

	/**
	 * Get viewed content from localStorage
	 *
	 * @returns {Object}
	 */
	function getViewedContent() {
		try {
			var stored = localStorage.getItem(STORAGE_KEY);
			if (stored) {
				return JSON.parse(stored);
			}
		} catch (e) {
			// localStorage not available or invalid JSON
		}
		return {};
	}

	/**
	 * Save viewed content to localStorage
	 *
	 * @param {Object} content
	 */
	function saveViewedContent(content) {
		try {
			localStorage.setItem(STORAGE_KEY, JSON.stringify(content));
		} catch (e) {
			// localStorage not available
		}
	}

	/**
	 * Update viewed content with new post
	 *
	 * @param {number} postId
	 * @param {string} postType
	 * @param {number} expiration
	 */
	function updateViewedContent(postId, postType, expiration) {
		var content = getViewedContent();

		if (!content[postType]) {
			content[postType] = {};
		}

		content[postType][postId] = expiration;
		saveViewedContent(content);
	}

	/**
	 * Clean expired entries from viewed content
	 */
	function cleanExpiredContent() {
		var content = getViewedContent();
		var now = Math.floor(Date.now() / 1000);
		var hasChanges = false;

		for (var postType in content) {
			if (content.hasOwnProperty(postType)) {
				for (var postId in content[postType]) {
					if (content[postType].hasOwnProperty(postId)) {
						if (content[postType][postId] < now) {
							delete content[postType][postId];
							hasChanges = true;
						}
					}
				}

				// Remove empty post type objects
				if (Object.keys(content[postType]).length === 0) {
					delete content[postType];
					hasChanges = true;
				}
			}
		}

		if (hasChanges) {
			saveViewedContent(content);
		}

		return content;
	}

	/**
	 * Get content containers based on post type
	 *
	 * @param {number} postId
	 * @returns {NodeList}
	 */
	function getContentContainers(postId) {
		var body = document.body;
		var containerSetting;

		// Check if this is a page or post
		if (body.classList.contains('page-id-' + postId)) {
			containerSetting = config.page_container || '';
		} else {
			containerSetting = config.post_container || '';
		}

		if (!containerSetting) {
			return [];
		}

		// Handle comma-separated selectors
		var selectors = containerSetting.split(',').map(function (s) {
			return s.trim();
		}).filter(function (s) {
			return s.length > 0;
		});

		var containers = [];
		selectors.forEach(function (selector) {
			var elements = document.querySelectorAll(selector);
			for (var i = 0; i < elements.length; i++) {
				containers.push(elements[i]);
			}
		});

		return containers;
	}

	var LEAD_IN_BLOCKS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'dl', 'blockquote', 'figure', 'table', 'pre', 'img', 'picture', 'video', 'audio', 'iframe'];
	var LEAD_IN_SKIP = ['script', 'style', 'noscript', 'template', 'svg', 'link', 'meta'];
	var LEAD_IN_SPACERS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div'];

	/**
	 * Whether a string has anything but whitespace and non-breaking spaces.
	 *
	 * @param {string} text
	 * @returns {boolean}
	 */
	function hasText(text) {
		return text.replace(/[\s\u00a0]+/g, '') !== '';
	}

	/**
	 * Whether an element has text directly inside it, not only in its children.
	 *
	 * @param {Element} el
	 * @returns {boolean}
	 */
	function hasOwnText(el) {
		for (var i = 0; i < el.childNodes.length; i++) {
			if (el.childNodes[i].nodeType === 3 && hasText(el.childNodes[i].nodeValue)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a block is an empty spacer: no text, and nothing in it but line breaks.
	 *
	 * @param {Element} el
	 * @returns {boolean}
	 */
	function isBlank(el) {
		if (LEAD_IN_SPACERS.indexOf(el.tagName.toLowerCase()) === -1 || hasText(el.textContent)) {
			return false;
		}
		var inner = el.getElementsByTagName('*');
		for (var i = 0; i < inner.length; i++) {
			if (inner[i].tagName.toLowerCase() !== 'br') {
				return false;
			}
		}
		return true;
	}

	/**
	 * Walk an element's children in reading order, counting content blocks,
	 * and remove everything after the block that uses up the count.
	 * Mirrors leaky_paywall_prune_lead_in() in functions.php.
	 *
	 * @param {Element} parent
	 * @param {{remaining: number}} state
	 * @returns {boolean} Whether the cut was made inside this element.
	 */
	function pruneLeadIn(parent, state) {
		var children = Array.prototype.slice.call(parent.childNodes);
		var cut = false;

		for (var i = 0; i < children.length; i++) {
			var node = children[i];

			if (cut) {
				parent.removeChild(node);
				continue;
			}

			if (node.nodeType !== 1) {
				continue;
			}

			var tag = node.tagName.toLowerCase();

			if (LEAD_IN_SKIP.indexOf(tag) !== -1) {
				continue;
			}

			if (LEAD_IN_BLOCKS.indexOf(tag) !== -1 || hasOwnText(node)) {
				if (!isBlank(node) && --state.remaining <= 0) {
					cut = true;
				}
				continue;
			}

			cut = pruneLeadIn(node, state);
		}

		return cut;
	}

	/**
	 * Extract lead-in content from container: everything up to and including
	 * its Nth content block (paragraph, heading, list, image...), wherever it
	 * sits, with the containers around it kept.
	 *
	 * @param {Element} container
	 * @param {number} numElements
	 * @returns {string}
	 */
	function getLeadInContent(container, numElements) {
		if (!numElements || numElements <= 0) {
			return '';
		}

		var clone = container.cloneNode(true);
		pruneLeadIn(clone, { remaining: numElements });

		return hasText(clone.innerHTML) ? clone.innerHTML : '';
	}

	/**
	 * Display the paywall content
	 *
	 * @param {string} nagContent
	 * @param {number} postId
	 */
	function displayPaywall(nagContent, postId) {
		var containers = getContentContainers(postId);
		var leadInElements = parseInt(config.lead_in_elements, 10) || 0;

		// A nag that brings its own teaser (the Lead In extension's custom
		// lead in) is shown in place of this one, not after it.
		if (nagContent.indexOf('data-lp-replaces-lead-in') !== -1) {
			leadInElements = 0;
		}

		containers.forEach(function (container, index) {
			var leadIn = getLeadInContent(container, leadInElements);

			if (containers.length > 1 && index > 0) {
				// For multiple containers, clear all but the first
				container.innerHTML = '';
			} else {
				container.innerHTML = leadIn + nagContent;
			}
			container.style.visibility = 'visible';
		});
	}

	/**
	 * Show the content (no paywall needed)
	 *
	 * @param {number} postId
	 */
	function showContent(postId) {
		var containers = getContentContainers(postId);

		containers.forEach(function (container) {
			container.style.visibility = 'visible';
		});
	}

	/**
	 * Check restrictions via REST API
	 *
	 * @param {number} postId
	 */
	function checkRestrictions(postId) {
		// Clean expired content first
		var viewedContent = cleanExpiredContent();

		var restUrl = config.rest_url || '/wp-json/leaky-paywall/v1/check-restrictions';

		// Build request
		var requestBody = {
			post_id: postId,
			viewed_content: viewedContent
		};

		var headers = {
			'Content-Type': 'application/json'
		};

		// Only send the nonce for logged-in users. For anonymous visitors,
		// omitting the header avoids 403 errors when a page cache serves a stale nonce.
		if ( config.nonce && document.body.classList.contains('logged-in') ) {
			headers['X-WP-Nonce'] = config.nonce;
		}

		// If the site doesn't answer in time, show the content, as on any
		// other failed check, rather than leave it hidden. A late answer is
		// ignored.
		var settled = false;
		var timeout = parseInt(config.timeout, 10) || 8000;
		var controller = typeof AbortController === 'function' ? new AbortController() : null;
		var timer = setTimeout(function () {
			if (settled) {
				return;
			}
			settled = true;
			if (controller) {
				controller.abort();
			}
			console.error('Leaky Paywall check timed out after ' + timeout + 'ms');
			showContent(postId);
		}, timeout);

		var fetchOptions = {
			method: 'POST',
			headers: headers,
			body: JSON.stringify(requestBody),
			credentials: 'same-origin'
		};

		if (controller) {
			fetchOptions.signal = controller.signal;
		}

		fetch(restUrl, fetchOptions)
			.then(function (response) {
				if (!response.ok) {
					throw new Error('Network response was not ok');
				}
				return response.json();
			})
			.then(function (data) {
				if (settled) {
					return;
				}
				settled = true;
				clearTimeout(timer);

				if (data.show_paywall && data.nag_content) {
					// Record the post where the paywall was shown so a later signup is
					// attributed to it even if the visitor didn't click a link in the nag.
					if (postId > 0) {
						document.cookie = 'lp_nag_loc=' + postId + ';path=/';
					}

					// If List Builder is active and handles this nag type,
					// skip the in-content nag — the slider will handle display via the event.
					// Only once its script is running: with the config alone (delayed by a
					// performance plugin, say) nothing opens the slider and the reader
					// would get the full article.
					var lb = window.LP_LIST_BUILDER_READY ? window.LP_LIST_BUILDER : null;
					var lbHandlesNag = lb && (
						data.nag_type === 'subscribe' ||
						(data.nag_type === 'upgrade' && lb.upgradeEnabled)
					);

					if (lbHandlesNag) {
						showContent(postId);
					} else {
						displayPaywall(data.nag_content, postId);
					}

					// Dispatch event for other plugins to hook into
					dispatchPaywallEvent('leaky_paywall_shown', {
						postId: postId,
						response: data
					});
				} else {
					showContent(postId);

					// Only update viewed content when access is granted.
					if (data.viewed_content) {
						saveViewedContent(data.viewed_content);
					}

					// Dispatch event for content access
					dispatchPaywallEvent('leaky_paywall_access_granted', {
						postId: postId,
						response: data
					});
				}
			})
			.catch(function (error) {
				if (settled) {
					return;
				}
				settled = true;
				clearTimeout(timer);

				// On error, show content to avoid blocking users
				console.error('Leaky Paywall check failed:', error);
				showContent(postId);
			});
	}

	/**
	 * Initialize
	 */
	function init() {
		// The script is running, so the fallback prompt (shown only when it
		// never runs) isn't needed.
		var fallbacks = document.querySelectorAll('.leaky-paywall-js-fallback');
		for (var i = 0; i < fallbacks.length; i++) {
			fallbacks[i].parentNode.removeChild(fallbacks[i]);
		}

		var postId = getPostIdFromBody();

		if (!postId) {
			return;
		}

		checkRestrictions(postId);
	}

	// Run on DOM ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	// Expose for external use if needed
	window.LeakyPaywallCheck = {
		checkRestrictions: checkRestrictions,
		getViewedContent: getViewedContent,
		updateViewedContent: updateViewedContent,
		cleanExpiredContent: cleanExpiredContent
	};

})();
