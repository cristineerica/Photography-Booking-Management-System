
document.addEventListener("DOMContentLoaded", () => {
    const $ = id => document.getElementById(id);

    /* GALLERY ELEMENTS */
    const imageButtons = Array.from(
        document.querySelectorAll(".cg-image-button")
    );

    const modal = $("galleryModal");
    const modalImage = $("modalImage");
    const modalTitle = $("modalTitle");
    const modalDescription = $("modalDescription");
    const modalCategory = $("modalCategory");
    const modalPhotoCount = $("modalPhotoCount");
    const closeButton = $("closeGalleryModal");
    const previousButton = $("previousPhoto");
    const nextButton = $("nextPhoto");

    /* CHECK REQUIRED ELEMENTS */
    if (!modal || !modalImage || !modalTitle ||
        !modalDescription || !modalCategory ||
        !modalPhotoCount || !closeButton ||
        !previousButton || !nextButton ||
        imageButtons.length === 0) {
        return;
    }

    /* CURRENT ALBUM STATE */
    let currentIndex = 0;
    let isZoomed = false;
    let lastOpenedButton = null;

    const imageWrapper = modalImage.closest(
        ".cg-modal-image-wrapper"
    );

    /* RESET IMAGE ZOOM */
    function resetZoom() {
        isZoomed = false;
        modalImage.style.transform = "scale(1)";
        modalImage.style.transformOrigin = "center center";
        modalImage.style.cursor = "zoom-in";
        modalImage.setAttribute("aria-pressed", "false");
        modalImage.title = "Click to zoom in";
    }

    /* DISPLAY SELECTED PHOTO */
    function showPhoto(index) {
        if (index < 0 || index >= imageButtons.length) {
            return;
        }

        currentIndex = index;
        const photo = imageButtons[currentIndex];

        resetZoom();

        modalImage.src = photo.dataset.image;
        modalImage.alt = photo.dataset.title ||
            "Photography Sample";

        modalTitle.textContent = photo.dataset.title ||
            "Photography Sample";

        modalDescription.textContent =
            photo.dataset.description || "";

        modalCategory.textContent =
            photo.dataset.categoryName || "Photography";

        modalPhotoCount.textContent =
            (currentIndex + 1) + " / " + imageButtons.length;

        previousButton.disabled = currentIndex === 0;
        nextButton.disabled =
            currentIndex === imageButtons.length - 1;
    }

    /* OPEN PHOTO VIEWER */
    function openPhoto(button) {
        const index = imageButtons.indexOf(button);

        if (index === -1 || modal.open) return;

        lastOpenedButton = button;

        showPhoto(index);
        modal.showModal();
        modal.scrollTop = 0;

        document.body.classList.add("cg-modal-open");
        closeButton.focus();
    }

    /* INDIVIDUAL PHOTO CLICK */
    imageButtons.forEach(button => {
        button.addEventListener("click", () => {
            openPhoto(button);
        });
    });

    /* CLOSE PHOTO VIEWER */
    function closeModal() {
        if (modal.open) modal.close();
    }

    closeButton.addEventListener("click", closeModal);

    modal.addEventListener("close", () => {
        resetZoom();

        document.body.classList.remove("cg-modal-open");
        modalImage.removeAttribute("src");

        if (lastOpenedButton?.isConnected) {
            lastOpenedButton.focus();
        }

        lastOpenedButton = null;
    });

    /* CLOSE WHEN CLICKING OUTSIDE */
    modal.addEventListener("click", event => {
        if (event.target === modal) {
            closeModal();
        }
    });

    /* PHOTO NAVIGATION */
    previousButton.addEventListener("click", () => {
        showPhoto(currentIndex - 1);
    });

    nextButton.addEventListener("click", () => {
        showPhoto(currentIndex + 1);
    });

    /* IMAGE ZOOM */
    function toggleZoom() {
        if (!modal.open) return;

        if (isZoomed) {
            resetZoom();
            return;
        }

        isZoomed = true;
        modalImage.style.transform = "scale(2)";
        modalImage.style.cursor = "zoom-out";
        modalImage.setAttribute("aria-pressed", "true");
        modalImage.title = "Click to zoom out";
    }

    modalImage.style.transition =
        window.matchMedia("(prefers-reduced-motion: reduce)").matches
        ? "none"
        : "transform 0.25s ease";

    modalImage.tabIndex = 0;
    modalImage.setAttribute("role", "button");
    modalImage.setAttribute("aria-label", "Toggle photo zoom");

    modalImage.addEventListener("click", toggleZoom);

    /* KEYBOARD ZOOM */
    modalImage.addEventListener("keydown", event => {
        if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            toggleZoom();
        }
    });

    /* MOVE AROUND ZOOMED PHOTO */
    if (imageWrapper) {
        imageWrapper.addEventListener("pointermove", event => {
            if (!isZoomed || event.pointerType !== "mouse") {
                return;
            }

            const rect = imageWrapper.getBoundingClientRect();

            if (!rect.width || !rect.height) return;

            const x = Math.max(0, Math.min(100,
                ((event.clientX - rect.left) / rect.width) * 100
            ));

            const y = Math.max(0, Math.min(100,
                ((event.clientY - rect.top) / rect.height) * 100
            ));

            modalImage.style.transformOrigin = `${x}% ${y}%`;
        });
    }

    /* KEYBOARD NAVIGATION */
    document.addEventListener("keydown", event => {
        if (!modal.open) return;

        if (event.key === "ArrowLeft") {
            event.preventDefault();
            showPhoto(currentIndex - 1);
        }

        if (event.key === "ArrowRight") {
            event.preventDefault();
            showPhoto(currentIndex + 1);
        }

        if (event.key === "Escape") {
            event.preventDefault();
            closeModal();
        }
    });

    /* INITIALIZE */
    resetZoom();
});