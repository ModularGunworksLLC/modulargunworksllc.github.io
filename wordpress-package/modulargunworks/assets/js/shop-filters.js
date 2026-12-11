/**
 * Department filter rail: collapsible sections, in-stock toggle, facet search.
 */
(function () {
  function onReady(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  onReady(function () {
    var root = document.getElementById('mgw-dept-filters');
    if (!root) {
      return;
    }

    root.querySelectorAll('.filter-toggle').forEach(function (btn) {
      var targetId = btn.getAttribute('data-target');
      var panel = targetId ? document.getElementById(targetId) : null;
      if (!panel) {
        return;
      }
      btn.addEventListener('click', function () {
        var open = panel.classList.toggle('active');
        btn.classList.toggle('active', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    });

    var instock = root.querySelector('.mgw-instock-toggle');
    if (instock) {
      instock.addEventListener('change', function () {
        var url = instock.checked ? instock.getAttribute('data-url-on') : instock.getAttribute('data-url-off');
        if (url) {
          window.location.href = url;
        }
      });
    }

    root.querySelectorAll('.filter-search-within').forEach(function (input) {
      var list = input.parentElement ? input.parentElement.querySelector('.filter-checklist') : null;
      if (!list) {
        return;
      }
      input.addEventListener('input', function () {
        var q = (input.value || '').toLowerCase();
        list.querySelectorAll('.filter-option').forEach(function (row) {
          var text = (row.textContent || '').toLowerCase();
          row.style.display = !q || text.indexOf(q) !== -1 ? '' : 'none';
        });
      });
    });
  });
})();
