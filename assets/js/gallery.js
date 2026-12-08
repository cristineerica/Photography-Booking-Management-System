
document.addEventListener("DOMContentLoaded", () => {
    const $ = id => document.getElementById(id);

    const searchInput = $("gallerySearch");
    const packageFilter = $("galleryFilter");
    const galleryGrid = $("galleryGrid");
    const albumGrid = $("albumGrid");
    const noResults = $("noGalleryResults");

    const currentAlbum = $("galleryPanel")?.dataset.currentAlbum || "";
    const insideAlbum = currentAlbum !== "";

    const galleryModal = $("galleryModal");
    const galleryForm = $("galleryForm");
    const modalTitle = $("galleryModalTitle");
    const galleryAction = $("galleryAction");
    const galleryId = $("galleryId");
    const titleInput = $("galleryTitle");
    const packageInput = $("galleryPackage");
    const descriptionInput = $("galleryDescription");
    const imageInput = $("galleryImage");
    const imagePreview = $("galleryPreview");
    const uploadPlaceholder = $("galleryUploadPlaceholder");
    const photoCount = $("galleryPhotoCount");
    const multiPreview = $("galleryMultiPreview");
    const saveButton = $("gallerySaveBtn");
    const viewModal = $("galleryViewModal");

    const MAX_PHOTOS = 10;
    const MAX_SIZE = 5 * 1024 * 1024;
    const allowedTypes = ["image/jpeg", "image/png", "image/webp"];

    let activeModal = null;
    let lastFocusedElement = null;
    let previousOverflow = "";
    let existingImage = "";
    let selectedFiles = [];
    let previewUrls = [];
    let isSubmitting = false;

    galleryModal.hidden = true;
    viewModal.hidden = true;

    /* SEARCH ALBUMS AND PHOTOS */
    function filterGallery() {
        const keyword = searchInput.value.trim().toLowerCase();
        const category = insideAlbum ? "all" : packageFilter.value;
        const activeGrid = insideAlbum ? galleryGrid : albumGrid;

        if (!activeGrid) {
            noResults.hidden = true;
            return;
        }

        const cards = activeGrid.querySelectorAll(".gallery-card");
        let visible = 0;

        cards.forEach(card => {
            const matchesSearch = (card.dataset.search || "")
                .toLowerCase().includes(keyword);

            const matchesPackage = category === "all" ||
                (card.dataset.package || "general") === category;

            const show = matchesSearch && matchesPackage;
            card.hidden = !show;

            if (show) visible++;
        });

        noResults.hidden = cards.length === 0 || visible > 0;
    }

    searchInput.addEventListener("input", filterGallery);
    packageFilter.addEventListener("change", filterGallery);

    /* MODAL CONTROLS */
    function openModal(modal) {
        if (!modal || activeModal) return;

        lastFocusedElement = document.activeElement;
        previousOverflow = document.body.style.overflow;
        activeModal = modal;

        modal.hidden = false;
        document.body.style.overflow = "hidden";

        const box = modal.querySelector(".gallery-modal-box");
        if (box) box.scrollTop = 0;

        modal.querySelector(".gallery-modal-close")
            ?.focus({ preventScroll: true });
    }

    function closeModal(modal) {
        if (!modal || activeModal !== modal || isSubmitting) return;

        modal.hidden = true;
        activeModal = null;
        document.body.style.overflow = previousOverflow;

        if (lastFocusedElement?.isConnected) {
            lastFocusedElement.focus({ preventScroll: true });
        }

        lastFocusedElement = null;
    }

    /* PREVIEW CLEANUP */
    function releasePreviewUrls() {
        previewUrls.forEach(url => URL.revokeObjectURL(url));
        previewUrls = [];
    }

    function syncFiles() {
        const transfer = new DataTransfer();
        selectedFiles.forEach(file => transfer.items.add(file));
        imageInput.files = transfer.files;
    }

    /* IMAGE VALIDATION */
    function validateImage(file) {
        if (!allowedTypes.includes(file.type)) {
            alert("Only JPG, PNG and WEBP images are allowed.");
            return false;
        }

        if (file.size <= 0) {
            alert("The selected image is empty.");
            return false;
        }

        if (file.size > MAX_SIZE) {
            alert(file.name + " exceeds the 5 MB limit.");
            return false;
        }

        return true;
    }

    /* SINGLE IMAGE PREVIEW */
    function showSinglePreview(source) {
        imagePreview.hidden = !source;
        uploadPlaceholder.hidden = !!source;

        if (source) {
            imagePreview.src = source;
        } else {
            imagePreview.removeAttribute("src");
        }
    }

    /* MULTIPLE IMAGE PREVIEWS */
    function renderPreviews() {
        releasePreviewUrls();
        multiPreview.replaceChildren();

        const editing = galleryAction.value === "edit";

        multiPreview.className = "gallery-multi-preview";
        multiPreview.hidden = editing || selectedFiles.length === 0;

        if (editing) {
            photoCount.textContent = selectedFiles.length
                ? "New replacement photo selected."
                : "Leave unchanged to keep the current photo.";

            if (selectedFiles.length) {
                const url = URL.createObjectURL(selectedFiles[0]);
                previewUrls.push(url);
                showSinglePreview(url);
            } else {
                showSinglePreview(existingImage);
            }

            return;
        }

        showSinglePreview("");

        photoCount.textContent =
            selectedFiles.length + " of " + MAX_PHOTOS + " photos selected";

        selectedFiles.forEach((file, index) => {
            const url = URL.createObjectURL(file);
            previewUrls.push(url);

            const card = document.createElement("div");
            card.className = "gallery-preview-card";

            const image = document.createElement("img");
            image.src = url;
            image.alt = file.name;
            image.className = "gallery-preview-thumbnail";

            const remove = document.createElement("button");
            remove.type = "button";
            remove.className = "gallery-preview-remove";
            remove.textContent = "×";
            remove.setAttribute("aria-label", "Remove " + file.name);

            remove.addEventListener("click", () => {
                if (isSubmitting) return;

                selectedFiles.splice(index, 1);
                syncFiles();
                renderPreviews();
            });

            const name = document.createElement("small");
            name.className = "gallery-preview-name";
            name.textContent = file.name;

            card.append(image, remove, name);
            multiPreview.appendChild(card);
        });
    }

    /* SELECT MULTIPLE PHOTOS */
    imageInput.addEventListener("change", () => {
        const incoming = Array.from(imageInput.files);

        for (const file of incoming) {
            if (!validateImage(file)) {
                syncFiles();
                return;
            }
        }

        if (galleryAction.value === "edit") {
            selectedFiles = incoming.slice(0, 1);
        } else {
            const combined = [...selectedFiles];

            incoming.forEach(file => {
                const duplicate = combined.some(old =>
                    old.name === file.name &&
                    old.size === file.size &&
                    old.lastModified === file.lastModified
                );

                if (!duplicate) combined.push(file);
            });

            if (combined.length > MAX_PHOTOS) {
                alert("Maximum of 10 photos per upload.");
                syncFiles();
                return;
            }

            selectedFiles = combined;
        }

        syncFiles();
        renderPreviews();
    });

    /* UPLOAD FORM MODE */
    function setUploadMode(editing) {
        imageInput.multiple = !editing;
        imageInput.required = !editing;
        imageInput.name = editing ? "image" : "images[]";

        modalTitle.textContent = editing
            ? "Edit Photo"
            : insideAlbum ? "Add Photos to Album" : "Upload Photos";

        saveButton.textContent = editing
            ? "Save Changes"
            : "Upload Photos";

        uploadPlaceholder.querySelector("p").textContent = editing
            ? "Select a replacement photo"
            : "Select photography images";

        uploadPlaceholder.querySelector("small").textContent = editing
            ? "JPG, PNG or WEBP - Maximum 5 MB"
            : "JPG, PNG or WEBP - Maximum 5 MB each. Up to 10 photos.";

        imageInput.setAttribute("aria-label", editing
            ? "Select replacement photo"
            : "Select photography images");
    }

    /* RESET SUBMISSION STATE */
    function resetButtons() {
        saveButton.disabled = false;
        saveButton.removeAttribute("aria-busy");
        $("closeGalleryModal").disabled = false;
        $("cancelGalleryModal").disabled = false;
    }

    /* ADD PHOTOS TO ALBUM */
    function openAddModal() {
        if (activeModal) return;

        galleryForm.reset();
        galleryAction.value = "add";
        galleryId.value = "";

        existingImage = "";
        selectedFiles = [];
        imageInput.value = "";

        /* AUTOMATIC ALBUM SELECTION */
        if (insideAlbum) {
            packageInput.value = currentAlbum === "general"
                ? ""
                : currentAlbum;
        } else {
            packageInput.value = "";
        }

        resetButtons();
        setUploadMode(false);
        renderPreviews();
        openModal(galleryModal);
    }

    $("openGalleryModal").addEventListener("click", openAddModal);

    /* EDIT INDIVIDUAL PHOTO */
    function openEditModal(details) {
        if (activeModal) return;

        galleryForm.reset();
        galleryAction.value = "edit";
        galleryId.value = details.id || "";
        titleInput.value = details.title || "";
        descriptionInput.value = details.description || "";
        packageInput.value = details.packageId ?? "";

        existingImage = details.image || "";
        selectedFiles = [];
        imageInput.value = "";

        resetButtons();
        setUploadMode(true);
        renderPreviews();
        openModal(galleryModal);
    }

    /* CLOSE UPLOAD FORM */
    function closeGalleryForm() {
        if (isSubmitting || activeModal !== galleryModal) return;

        closeModal(galleryModal);
        galleryForm.reset();

        existingImage = "";
        selectedFiles = [];
        imageInput.value = "";

        releasePreviewUrls();
        multiPreview.replaceChildren();
        multiPreview.hidden = true;
        photoCount.textContent = "";

        showSinglePreview("");
        resetButtons();
    }

    ["closeGalleryModal", "cancelGalleryModal", "galleryModalOverlay"]
        .forEach(id => $(id).addEventListener("click", closeGalleryForm));

    /* VIEW PHOTO DETAILS */
    function setText(id, value) {
        $(id).textContent = value == null || value === ""
            ? "N/A"
            : String(value);
    }

    function openViewModal(details) {
        if (activeModal) return;

        const viewImage = $("viewGalleryImage");

        if (details.image) {
            viewImage.src = details.image;
            viewImage.alt = details.title || "Gallery photo";
            viewImage.hidden = false;
        } else {
            viewImage.removeAttribute("src");
            viewImage.hidden = true;
        }

        setText("viewGalleryTitle", details.title);
        setText("viewGalleryDescription",
            details.description || "No description provided.");
        setText("viewGalleryPackage",
            details.package || "General Photography");
        setText("viewGalleryDate", details.created);

        openModal(viewModal);
    }

    /* VIEW AND EDIT BUTTONS */
    galleryGrid.addEventListener("click", event => {
        const button = event.target.closest(
            ".gallery-view-btn, .gallery-edit-btn"
        );

        if (!button || !button.dataset.details) return;

        try {
            const details = JSON.parse(button.dataset.details);

            if (button.classList.contains("gallery-view-btn")) {
                openViewModal(details);
            } else {
                openEditModal(details);
            }
        } catch (error) {
            console.error("Unable to load photo details.", error);
            alert("Unable to display photo details.");
        }
    });

    /* CLOSE VIEW MODAL */
    function closeViewModal() {
        if (activeModal !== viewModal) return;

        closeModal(viewModal);

        const image = $("viewGalleryImage");
        image.removeAttribute("src");
        image.hidden = true;
    }

    ["closeGalleryView", "galleryViewDone", "galleryViewOverlay"]
        .forEach(id => $(id).addEventListener("click", closeViewModal));

    /* FORM SUBMISSION */
    galleryForm.addEventListener("submit", event => {
        if (isSubmitting) {
            event.preventDefault();
            return;
        }

        const title = titleInput.value.trim();
        const editing = galleryAction.value === "edit";

        function fail(message, field) {
            event.preventDefault();
            alert(message);
            field?.focus();
        }

        if (!title || title.length > 150) {
            return fail("Enter a valid photo title.", titleInput);
        }

        if (!editing && selectedFiles.length === 0) {
            return fail("Please select at least one photo.", imageInput);
        }

        if (selectedFiles.length > (editing ? 1 : MAX_PHOTOS)) {
            return fail("Too many photos selected.", imageInput);
        }

        for (const file of selectedFiles) {
            if (!validateImage(file)) {
                event.preventDefault();
                return;
            }
        }

        if (new TextEncoder().encode(descriptionInput.value).length > 60000) {
            return fail("Description is too long.", descriptionInput);
        }

        titleInput.value = title;
        descriptionInput.value = descriptionInput.value.trim();

        syncFiles();

        isSubmitting = true;
        saveButton.disabled = true;
        saveButton.setAttribute("aria-busy", "true");

        saveButton.textContent = editing
            ? "Saving Changes..."
            : "Uploading " + selectedFiles.length + " photo(s)...";

        $("closeGalleryModal").disabled = true;
        $("cancelGalleryModal").disabled = true;

        multiPreview.querySelectorAll("button").forEach(button => {
            button.disabled = true;
        });
    });

    /* DELETE INDIVIDUAL PHOTO */
    document.querySelectorAll(".gallery-delete-form").forEach(form => {
        form.addEventListener("submit", event => {
            const button = form.querySelector(".gallery-delete-btn");

            if (button?.disabled) {
                event.preventDefault();
                return;
            }

            const title = form.closest(".gallery-card")
                ?.querySelector("h4")?.textContent.trim() || "this photo";

            if (!confirm(
                'Are you sure you want to delete "' + title +
                '"?\n\nThis photo will be permanently removed from its album.'
            )) {
                event.preventDefault();
                return;
            }

            if (button) {
                button.disabled = true;
                button.textContent = "Deleting...";
            }
        });
    });

    /* KEYBOARD AND MODAL ACCESSIBILITY */
    document.addEventListener("keydown", event => {
        if (!activeModal || activeModal.hidden) return;

        if (event.key === "Escape") {
            event.preventDefault();

            if (isSubmitting) return;

            if (activeModal === galleryModal) {
                closeGalleryForm();
            } else {
                closeViewModal();
            }

            return;
        }

        if (event.key === "Tab") {
            const elements = Array.from(activeModal.querySelectorAll(
                'button:not([disabled]), a[href], ' +
                'input:not([disabled]):not([type="hidden"]), ' +
                'select:not([disabled]), textarea:not([disabled]), ' +
                '[tabindex]:not([tabindex="-1"])'
            )).filter(element => element.getClientRects().length > 0);

            if (!elements.length) {
                event.preventDefault();
                return;
            }

            const first = elements[0];
            const last = elements[elements.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    /* CLEAN UP */
    window.addEventListener("pagehide", releasePreviewUrls);

    window.addEventListener("pageshow", event => {
        if (event.persisted) window.location.reload();
    });

    filterGallery();
});