document.querySelectorAll("[data-password-toggle]").forEach((button) => {
	const input = document.getElementById(button.getAttribute("aria-controls"));
	if (!input) {
		return;
	}

	button.addEventListener("click", () => {
		const isVisible = input.type === "password";
		input.type = isVisible ? "text" : "password";
		button.textContent = isVisible ? "ซ่อน" : "แสดง";
		button.setAttribute("aria-pressed", String(isVisible));
	});
});

const menuToggle = document.querySelector(".menu-toggle");
const primaryNavigation = document.querySelector("#primary-navigation");
const cartTrigger = document.querySelector("#cart-trigger");
const cartOverlay = document.querySelector("#cart-overlay");
const cartItems = document.querySelector("#drawer-items");
const cartCount = document.querySelector("#cart-count");
const cartFeedback = document.querySelector("#cart-feedback");
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
const currency = new Intl.NumberFormat("th-TH");

if (menuToggle && primaryNavigation) {
	const navigationLinks = primaryNavigation.querySelectorAll("a");

	const setMenuOpen = (isOpen) => {
		menuToggle.setAttribute("aria-expanded", String(isOpen));
		menuToggle.setAttribute("aria-label", isOpen ? "ปิดเมนู" : "เปิดเมนู");
		primaryNavigation.classList.toggle("is-open", isOpen);
	};

	menuToggle.addEventListener("click", () => {
		const isOpen = menuToggle.getAttribute("aria-expanded") !== "true";
		setMenuOpen(isOpen);
	});

	navigationLinks.forEach((link) => {
		link.addEventListener("click", () => setMenuOpen(false));
	});

	document.addEventListener("keydown", (event) => {
		if (event.key === "Escape") {
			setMenuOpen(false);
		}
	});
}

const setCartFeedback = (message) => {
	if (cartFeedback) {
		cartFeedback.textContent = message;
	}
};

const renderCart = (summary) => {
	if (!cartItems) {
		return;
	}

	cartItems.replaceChildren();
	if (cartCount) {
		cartCount.textContent = String(summary.count);
		cartCount.hidden = summary.count === 0;
	}

	const drawerCount = document.querySelector("#drawer-count");
	if (drawerCount) {
		drawerCount.textContent = summary.count ? `(${summary.count})` : "";
	}
	const total = document.querySelector("#drawer-total");
	if (total) {
		total.textContent = `฿${currency.format(summary.total)}`;
	}
	const emptyState = document.querySelector("#drawer-empty");
	const footer = document.querySelector("#drawer-footer");
	if (emptyState) {
		emptyState.hidden = summary.items.length > 0;
	}
	if (footer) {
		footer.hidden = summary.items.length === 0;
	}

	summary.items.forEach((item) => {
		const row = document.createElement("li");
		row.className = "drawer-item";

		const image = document.createElement("img");
		image.src = item.image;
		image.alt = "";

		const info = document.createElement("div");
		info.className = "drawer-item-info";
		const name = document.createElement("h3");
		name.textContent = item.name;
		const price = document.createElement("p");
		price.textContent = `฿${currency.format(item.line_total)}`;
		info.append(name, price);

		const controls = document.createElement("div");
		controls.className = "cart-controls";
		controls.append(
			createCartButton("−", "update", item, item.quantity - 1, `ลดจำนวน ${item.name}`),
		);
		const quantity = document.createElement("span");
		quantity.textContent = String(item.quantity);
		controls.append(quantity);
		const addButton = createCartButton("+", "update", item, item.quantity + 1, `เพิ่มจำนวน ${item.name}`);
		addButton.disabled = item.quantity >= Math.min(99, item.stock);
		controls.append(addButton);
		const removeButton = createCartButton("ลบ", "remove", item, null, `ลบ ${item.name}`);
		removeButton.classList.add("cart-remove");
		controls.append(removeButton);

		row.append(image, info, controls);
		cartItems.append(row);
	});
};

const createCartButton = (label, operation, item, quantity, ariaLabel) => {
	const button = document.createElement("button");
	button.type = "button";
	button.textContent = label;
	button.setAttribute("aria-label", ariaLabel);
	button.dataset.cartOperation = operation;
	button.dataset.productId = item.id;
	if (quantity !== null) {
		button.dataset.quantity = String(quantity);
	}
	return button;
};

const requestCart = async (formData = null) => {
	const options = formData
		? { method: "POST", body: formData, headers: { Accept: "application/json" } }
		: { headers: { Accept: "application/json" } };
	const response = await fetch(formData ? "?action=cart" : "?action=cart-data", options);
	const data = await response.json();
	if (!response.ok) {
		throw new Error(data.error || "ไม่สามารถอัปเดตตะกร้าได้");
	}
	renderCart(data);
	return data;
};

const setCartOpen = (isOpen) => {
	if (!cartOverlay) {
		return;
	}
	cartOverlay.hidden = !isOpen;
	document.body.classList.toggle("cart-open", isOpen);
	if (isOpen) {
		cartOverlay.querySelector(".cart-close")?.focus();
	} else {
		cartTrigger?.focus();
		setCartFeedback("");
	}
};

if (cartTrigger && cartOverlay) {
	cartTrigger.addEventListener("click", async () => {
		setCartOpen(true);
		try {
			await requestCart();
		} catch (error) {
			setCartFeedback(error.message);
		}
	});

	cartOverlay.addEventListener("click", async (event) => {
		const closeButton = event.target.closest("[data-close-cart]");
		if (closeButton) {
			setCartOpen(false);
			return;
		}

		const button = event.target.closest("[data-cart-operation]");
		if (!button) {
			return;
		}

		const formData = new FormData();
		formData.set("csrf_token", csrfToken || "");
		formData.set("operation", button.dataset.cartOperation);
		formData.set("product_id", button.dataset.productId);
		if (button.dataset.quantity !== undefined) {
			formData.set("quantity", button.dataset.quantity);
		}
		button.disabled = true;
		try {
			await requestCart(formData);
			if (document.querySelector(".checkout-page")) {
				window.location.reload();
			}
		} catch (error) {
			setCartFeedback(error.message);
			button.disabled = false;
		}
	});
}

document.querySelectorAll("[data-cart-form]").forEach((form) => {
	form.addEventListener("submit", async (event) => {
		if (form.closest(".cart-page")) {
			return;
		}
		event.preventDefault();
		const button = form.querySelector('button[type="submit"]');
		if (button) {
			button.disabled = true;
		}
		try {
			await requestCart(new FormData(form));
			if (form.querySelector('[name="operation"]')?.value === "add") {
				setCartOpen(true);
				setCartFeedback("เพิ่มสินค้าลงในตะกร้าแล้ว");
			}
		} catch (error) {
			if (cartOverlay) {
				setCartOpen(true);
				setCartFeedback(error.message);
			} else {
				window.alert(error.message);
			}
		} finally {
			if (button) {
				button.disabled = false;
			}
		}
	});
});

document.addEventListener("keydown", (event) => {
	if (event.key === "Escape" && cartOverlay && !cartOverlay.hidden) {
		setCartOpen(false);
	}
});

const successDialog = document.querySelector("#order-success");
if (successDialog) {
	document.body.classList.add("cart-open");
	successDialog.querySelector("[data-close-success]")?.addEventListener("click", () => {
		successDialog.hidden = true;
		document.body.classList.remove("cart-open");
	});
}

const revealItems = document.querySelectorAll(
	".section-heading, .introduction-grid, .product-card, .collection-card, .gift-card, .gift-detail-layout, .closing-cta",
);

revealItems.forEach((item, index) => {
	item.classList.add("luxury-reveal");
	item.style.setProperty("--reveal-delay", `${Math.min((index % 3) * 90, 180)}ms`);
});

if ("IntersectionObserver" in window) {
	const revealObserver = new IntersectionObserver(
		(entries, observer) => {
			entries.forEach((entry) => {
				if (!entry.isIntersecting) {
					return;
				}
				entry.target.classList.add("is-visible");
				observer.unobserve(entry.target);
			});
		},
		{ threshold: 0.12, rootMargin: "0px 0px -40px" },
	);
	revealItems.forEach((item) => revealObserver.observe(item));
} else {
	revealItems.forEach((item) => item.classList.add("is-visible"));
}

if (window.matchMedia("(pointer:fine)").matches) {
	const cursorGlow = document.createElement("div");
	cursorGlow.className = "luxury-cursor-glow";
	cursorGlow.setAttribute("aria-hidden", "true");
	document.body.append(cursorGlow);

	window.addEventListener("pointermove", (event) => {
		cursorGlow.style.left = `${event.clientX}px`;
		cursorGlow.style.top = `${event.clientY}px`;
		cursorGlow.classList.add("is-active");
	}, { passive: true });

	document.documentElement.addEventListener("pointerleave", () => {
		cursorGlow.classList.remove("is-active");
	});
}
