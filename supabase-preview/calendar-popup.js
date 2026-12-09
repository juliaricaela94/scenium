(() => {
  function setupCalendarDetails() {
    const calendar = document.getElementById("owner-booking-calendar");
    const dialog = document.getElementById("oc-details-dialog");
    const openButton = document.getElementById("oc-open-details");

    if (!calendar || !dialog || !openButton) return;

    // Reopen details after a selected-date link reloads this page.
    const openOnLoad = new URLSearchParams(window.location.search).get('calendar_details') === '1';
    dialog.querySelectorAll('a[href]').forEach((link) => {
      if (link.href.includes('calendar_month=')) {
        const url = new URL(link.href);
        url.searchParams.set('calendar_details', '1');
        link.href = url.href;
      }
    });

    // Keep the popup outside dashboard animation/layout containers.
    document.body.appendChild(dialog);

    function openDetails() {
      if (!dialog.open) dialog.showModal();
      document.body.classList.add("oc-popup-open");
    }
    // Date selection on the compact calendar opens its details after reload.
    calendar.querySelectorAll('a.oc-day').forEach((link) => {
      const url = new URL(link.href);
      url.searchParams.set('calendar_details', '1');
      link.href = url.href;
    });
    if (openOnLoad) openDetails();

    openButton.addEventListener("click", () => {
      if (!dialog.open) {
        dialog.showModal();
        document.body.classList.add("oc-popup-open");
      }
    });

    dialog.addEventListener("close", () => {
      document.body.classList.remove("oc-popup-open");
      openButton.focus();
    });

    dialog.addEventListener("click", (event) => {
      if (event.target !== dialog) return;

      const bounds = dialog.getBoundingClientRect();

      if (
        event.clientX < bounds.left ||
        event.clientX > bounds.right ||
        event.clientY < bounds.top ||
        event.clientY > bounds.bottom
      ) {
        dialog.close();
      }
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", setupCalendarDetails);
  } else {
    setupCalendarDetails();
  }
})();