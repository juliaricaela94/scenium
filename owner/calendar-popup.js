(() => {
  function setupCalendarDetails() {
    const calendar = document.getElementById("owner-booking-calendar");
    const dialog = document.getElementById("oc-details-dialog");
    const openButton = document.getElementById("oc-open-details");

    if (!calendar || !dialog || !openButton) return;

    // Keep the popup outside dashboard animation/layout containers.
    document.body.appendChild(dialog);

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