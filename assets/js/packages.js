
document.addEventListener("DOMContentLoaded", () => {
    const $ = id => document.getElementById(id);
    const modal = $("packageModal"), form = $("packageForm");
    const addBtn = $("addPackageBtn"), closeBtn = $("closeModalBtn");
    const cancelBtn = $("cancelModalBtn"), title = $("modalTitle");
    const idField = $("packageId"), nameField = $("packageName");
    const descriptionField = $("packageDescription");
    const priceField = $("packagePrice");
    const statusField = $("packageStatus");
    const imageField = $("packageImage");
    const imageLabel = $("currentImageLabel");
    const pricingItems = $("pricingItems");
    const addPricingBtn = $("addPricingItem");

    if (![modal, form, addBtn, closeBtn, cancelBtn, title,
        idField, nameField, descriptionField, priceField,
        statusField, imageField, imageLabel, pricingItems,
        addPricingBtn].every(Boolean)) return;

    const saveBtn = form.querySelector('button[type="submit"]');
    const preview = document.createElement("img");

    preview.alt = "Package cover photo preview";

    Object.assign(preview.style, {
        width: "100%",
        maxHeight: "180px",
        objectFit: "contain",
        borderRadius: "8px",
        marginTop: "8px"
    });

    preview.hidden = true;
    imageLabel.after(preview);

    let existing = "", objectUrl = "", submitting = false;
    let previousFocus, previousOverflow;

    const allowed = ["image/jpeg", "image/png", "image/webp"];

    /* PRICING BREAKDOWN */

    function calculateTotal() {
        let cents = 0;

        pricingItems.querySelectorAll(".pricing-amount").forEach(input => {
            const amount = Number(input.value);

            if (Number.isFinite(amount) && amount >= 0) {
                cents += Math.round(amount * 100);
            }
        });

        priceField.value = (cents / 100).toFixed(2);
        return cents / 100;
    }

    function addPricingRow(name = "", amount = "") {
        if (pricingItems.children.length >= 20) {
            alert("Maximum of 20 pricing inclusions.");
            return;
        }

        const row = document.createElement("div");
        row.className = "pricing-row";

        const itemInput = document.createElement("input");
        itemInput.type = "text";
        itemInput.name = "item_name[]";
        itemInput.className = "pricing-name";
        itemInput.placeholder = "Service or inclusion";
        itemInput.maxLength = 150;
        itemInput.required = true;
        itemInput.value = name;
        itemInput.setAttribute("aria-label", "Inclusion name");

        const amountInput = document.createElement("input");
        amountInput.type = "number";
        amountInput.name = "item_amount[]";
        amountInput.className = "pricing-amount";
        amountInput.placeholder = "Amount";
        amountInput.min = "0";
        amountInput.max = "99999999.99";
        amountInput.step = "0.01";
        amountInput.required = true;
        amountInput.value = amount;
        amountInput.setAttribute("aria-label", "Inclusion amount");

        const removeBtn = document.createElement("button");
        removeBtn.type = "button";
        removeBtn.className = "remove-pricing-btn";
        removeBtn.innerHTML = '<i class="icon icon-trash-2"></i>';
        removeBtn.setAttribute("aria-label", "Remove inclusion");
        removeBtn.title = "Remove inclusion";

        amountInput.addEventListener("input", calculateTotal);

        removeBtn.addEventListener("click", () => {
            if (pricingItems.children.length <= 1) {
                alert("At least one inclusion is required.");
                return;
            }

            row.remove();
            calculateTotal();
        });

        row.append(itemInput, amountInput, removeBtn);
        pricingItems.appendChild(row);
        calculateTotal();
    }

    addPricingBtn.addEventListener("click", () => {
        addPricingRow();
    });

    function resetPricing() {
        pricingItems.replaceChildren();
        priceField.value = "0.00";
    }

    /* IMAGE VALIDATION */

    function valid(file) {
        return allowed.includes(file.type) &&
            file.size > 0 &&
            file.size <= 5 * 1024 * 1024;
    }

    /* IMAGE PREVIEW */

    function render() {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = "";

        const file = imageField.files[0];
        let src = "";

        if (file) {
            src = objectUrl = URL.createObjectURL(file);
            imageLabel.textContent = "Selected: " + file.name;
        } else if (/^assets\/images\/packages\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/i.test(existing)) {
            src = "../" + existing;
            imageLabel.textContent =
                "Current cover photo (leave unchanged to keep it).";
        } else {
            imageLabel.textContent = "No cover photo selected.";
        }

        preview.hidden = !src;

        if (src) {
            preview.src = src;
        } else {
            preview.removeAttribute("src");
        }
    }

    /* OPEN MODAL */

    function open() {
        previousFocus = document.activeElement;
        previousOverflow = document.body.style.overflow;

        modal.hidden = false;
        document.body.style.overflow = "hidden";

        render();
        nameField.focus();
    }

    /* CLOSE MODAL */

    function close() {
        if (submitting) return;

        modal.hidden = true;
        document.body.style.overflow = previousOverflow || "";

        form.reset();
        resetPricing();

        existing = "";
        render();

        previousFocus?.focus();
    }

    /* ADD PACKAGE */

    addBtn.addEventListener("click", () => {
        form.reset();
        resetPricing();

        existing = "";
        idField.value = "0";
        statusField.value = "active";

        addPricingRow();

        title.textContent = "Add Photography Package";
        open();
    });

    /* EDIT PACKAGE */

    document.querySelectorAll(".edit-btn").forEach(button => {
        button.addEventListener("click", () => {
            let data;

            try {
                data = JSON.parse(button.dataset.package);
            } catch {
                alert("Unable to load package details.");
                return;
            }

            form.reset();
            resetPricing();

            idField.value = data.id;
            nameField.value = data.package_name;
            descriptionField.value = data.description ?? "";
            statusField.value = data.status;
            existing = data.image_path || "";

            if (Array.isArray(data.price_details) &&
                data.price_details.length > 0) {

                data.price_details.forEach(detail => {
                    addPricingRow(
                        detail.item_name,
                        detail.amount
                    );
                });

            } else {
                addPricingRow(
                    "Photography Package",
                    data.price
                );
            }

            calculateTotal();

            title.textContent = "Edit Photography Package";
            open();
        });
    });

    /* SINGLE IMAGE PREVIEW */

    imageField.addEventListener("change", () => {
        const file = imageField.files[0];

        if (file && !valid(file)) {
            alert("Choose a JPG, PNG or WEBP photo up to 5 MB.");
            imageField.value = "";
        }

        render();
    });

    /* MODAL CONTROLS */

    closeBtn.addEventListener("click", close);
    cancelBtn.addEventListener("click", close);

    modal.addEventListener("click", e => {
        if (e.target === modal) close();
    });

    document.addEventListener("keydown", e => {
        if (modal.hidden) return;

        if (e.key === "Escape") {
            e.preventDefault();
            close();
        }

        if (e.key === "Tab") {
            const controls = [...modal.querySelectorAll(
                'button:not([disabled]), input:not([disabled]), textarea, select, a[href]'
            )].filter(el => el.getClientRects().length);

            const first = controls[0];
            const last = controls[controls.length - 1];

            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last?.focus();
            } else if (!e.shiftKey &&
                document.activeElement === last) {
                e.preventDefault();
                first?.focus();
            }
        }
    });

    /* FORM VALIDATION */

    form.addEventListener("submit", e => {
        if (submitting) {
            e.preventDefault();
            return;
        }

        function fail(message, field) {
            e.preventDefault();
            alert(message);
            field?.focus();
        }

        const name = nameField.value.trim();
        const description = descriptionField.value.trim();

        if (!name || name.length > 150) {
            return fail("Enter a valid package name.", nameField);
        }

        if (!description) {
            return fail("Enter a package description.", descriptionField);
        }

        const rows = pricingItems.querySelectorAll(".pricing-row");

        if (!rows.length || rows.length > 20) {
            return fail("Add 1 to 20 pricing inclusions.", addPricingBtn);
        }

        for (const row of rows) {
            const item = row.querySelector(".pricing-name");
            const amount = row.querySelector(".pricing-amount");

            if (!item.value.trim() || item.value.trim().length > 150) {
                return fail("Enter a valid inclusion name.", item);
            }

            if (!/^\d{1,8}(\.\d{1,2})?$/.test(amount.value)) {
                return fail("Enter a valid inclusion amount.", amount);
            }

            if (Number(amount.value) < 0 ||
                Number(amount.value) > 99999999.99) {
                return fail("Invalid inclusion amount.", amount);
            }

            item.value = item.value.trim();
        }

        const total = calculateTotal();

        if (total <= 0 || total > 99999999.99) {
            return fail("Enter a valid total package price.", priceField);
        }

        if (!["active", "inactive"].includes(statusField.value)) {
            return fail("Select a valid status.", statusField);
        }

        if (imageField.files[0] && !valid(imageField.files[0])) {
            return fail("Invalid cover photo.", imageField);
        }

        nameField.value = name;
        descriptionField.value = description;

        submitting = true;

        saveBtn.disabled = true;
        saveBtn.textContent = "Saving Package...";
        saveBtn.setAttribute("aria-busy", "true");

        closeBtn.disabled = true;
        cancelBtn.disabled = true;
        addPricingBtn.disabled = true;
    });

    /* ACTIVATE / DEACTIVATE */

    document.querySelectorAll(".toggle-form").forEach(toggleForm => {
        toggleForm.addEventListener("submit", e => {
            const button = toggleForm.querySelector("button");
            const action = button.textContent.trim().toLowerCase();

            if (!confirm("Are you sure you want to " + action + " this package?")) {
                e.preventDefault();
                return;
            }

            button.disabled = true;
            button.textContent = "Updating...";
        });
    });

    /* SEARCH PACKAGES */

    const search = $("packageSearch");

    search?.addEventListener("input", () => {
        const keyword = search.value.toLowerCase().trim();
        let visible = 0;

        document.querySelectorAll(".package-card").forEach(card => {
            const matches = (card.dataset.search || "")
                .toLowerCase().includes(keyword);

            card.hidden = !matches;

            if (matches) visible++;
        });

        const empty = $("noSearchResults");

        if (empty) empty.hidden = visible !== 0;
    });

    window.addEventListener("pageshow", e => {
        if (e.persisted) window.location.reload();
    });
});