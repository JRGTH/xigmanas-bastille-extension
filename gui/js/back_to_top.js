// Back to top button of the long pages. The title comes from data-title of the script tag.
// The XigmaNAS layout may scroll an inner container instead of the window, so listen to every
// scroll (capture phase) and remember what moved. The button hangs from <body>, so no ancestor
// (transform/overflow) can break position:fixed
(function() {
	var title = document.currentScript.getAttribute('data-title') || 'Back to top';
	$(function() {
		$('<button type="button" id="back-to-top"><svg class="back-to-top-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button>')
			.attr({ title: title, 'aria-label': title })
			.appendTo('body');
		var scroller = null;
		document.addEventListener('scroll', function(e) {
			var isDoc = (e.target === document);
			var el = isDoc ? window : e.target;
			var top = isDoc ? (window.pageYOffset || document.documentElement.scrollTop) : e.target.scrollTop;
			// a long list in a tall window may scroll only a little: half of what there is to scroll is enough
			var box = isDoc ? document.documentElement : e.target;
			if (top > Math.min(300, (box.scrollHeight - box.clientHeight) / 2)) {
				scroller = el;
				$('#back-to-top').addClass('visible');
			} else if (el === scroller) {
				$('#back-to-top').removeClass('visible');
			}
		}, true);
		$(document).on('click', '#back-to-top', function() {
			(scroller || window).scrollTo({ top: 0, behavior: 'smooth' });
		});
	});
})();
