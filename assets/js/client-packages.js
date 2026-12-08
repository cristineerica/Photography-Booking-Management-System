
document.addEventListener("DOMContentLoaded", () => {
    const modal = document.getElementById("packagePhotoModal");
    const image = document.getElementById("packagePhotoImage");
    const title = document.getElementById("packagePhotoTitle");
    const closeBtn = document.getElementById("closePackagePhoto");
    const doneBtn = document.getElementById("packagePhotoDone");
    const buttons = document.querySelectorAll(".cp-image-button");

    if (!modal || !image || !title || !closeBtn || !doneBtn) return;

    let activeButton = null;
    let previousOverflow = "";

    /* OPEN FULL PHOTO */
    buttons.forEach(button => {
        button.addEventListener("click", () => {
            const src = button.dataset.image;
            const name = button.dataset.title || "Package Photo";

            if (!src || modal.open) return;

            activeButton = button;
            previousOverflow = document.body.style.overflow;

            image.src = src;
            image.alt = name;
            title.textContent = name;

            modal.showModal();
            document.body.style.overflow = "hidden";

            closeBtn.focus();
        });
    });

    /* CLOSE PHOTO VIEWER */
    function closePhoto() {
        if (modal.open) {
            modal.close();
        }
    }

    closeBtn.addEventListener("click", closePhoto);
    doneBtn.addEventListener("click", closePhoto);

    /* CLOSE WHEN CLICKING OUTSIDE */
    modal.addEventListener("click", event => {
        if (event.target !== modal) return;

        const rect = modal.getBoundingClientRect();

        if (
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom
        ) {
            closePhoto();
        }
    });

    /* RESET VIEWER AFTER CLOSING */
    modal.addEventListener("close", () => {
        document.body.style.overflow = previousOverflow;

        image.removeAttribute("src");
        image.alt = "";
        title.textContent = "";

        if (activeButton) {
            activeButton.focus();
            activeButton = null;
        }
    });
});