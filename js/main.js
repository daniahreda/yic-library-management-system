/* ================= main.js =================
   Phase 3 & 4: all data comes from PHP + MySQL.
   JavaScript handles client-side validation and confirmations only.
   (The server validates everything again - never trust the browser.)
*/

function showFormErrors(form, errors) {
    let box = form.querySelector(".js-errors");
    if (!box) {
        box = document.createElement("div");
        box.className = "js-errors";
        form.prepend(box);
    }
    box.innerHTML = "";
    errors.forEach(function (msg) {
        const p = document.createElement("p");
        p.className = "flash flash-error";
        p.textContent = msg;
        box.appendChild(p);
    });
    return errors.length === 0;
}

function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

function localTodayStr() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

const nameRegex = /^[a-zA-Z\u0600-\u06FF' -]{3,100}$/;

/* ---------- Login ---------- */
const loginForm = document.getElementById("loginForm");
if (loginForm) {
    loginForm.addEventListener("submit", function (event) {
        const errors = [];
        const email = document.getElementById("email").value.trim();
        const password = document.getElementById("password").value;

        if (!isValidEmail(email)) errors.push("Please enter a valid email.");
        if (password === "") errors.push("Please enter your password.");

        if (!showFormErrors(loginForm, errors)) event.preventDefault();
    });
}

/* ---------- Register ---------- */
const registerForm = document.getElementById("registerForm");
if (registerForm) {
    registerForm.addEventListener("submit", function (event) {
        const errors = [];
        const name = document.getElementById("name").value.trim();
        const email = document.getElementById("email").value.trim();
        const password = document.getElementById("password").value;
        const confirm = document.getElementById("confirm_password").value;

        if (!nameRegex.test(name)) errors.push("Name must be 3-100 letters.");
        if (!isValidEmail(email)) errors.push("Please enter a valid email.");
        if (password.length < 6) errors.push("Password must be at least 6 characters.");
        else if (password !== confirm) errors.push("Passwords do not match.");

        if (!showFormErrors(registerForm, errors)) event.preventDefault();
    });
}

/* ---------- Admin: book form ---------- */
const bookForm = document.getElementById("bookForm");
if (bookForm) {
    bookForm.addEventListener("submit", function (event) {
        const errors = [];
        const title = document.getElementById("bookTitle").value.trim();
        const author = document.getElementById("bookAuthor").value.trim();
        const category = document.getElementById("bookCategory").value.trim();
        const isbn = document.getElementById("bookIsbn").value.trim();
        const copies = Number(document.getElementById("bookCopies").value);

        if (!title || !author || !category) errors.push("Title, author and category are required.");
        if (!/^[0-9X-]{10,30}$/.test(isbn)) errors.push("ISBN must be 10-30 digits/dashes.");
        if (!Number.isInteger(copies) || copies < 1) errors.push("Copies must be at least 1.");

        if (!showFormErrors(bookForm, errors)) event.preventDefault();
    });
}

/* ---------- Admin: add student ---------- */
const studentForm = document.getElementById("studentForm");
if (studentForm) {
    studentForm.addEventListener("submit", function (event) {
        const errors = [];
        const name = document.getElementById("studentName").value.trim();
        const email = document.getElementById("studentEmail").value.trim();
        const password = document.getElementById("studentPassword").value;

        if (!nameRegex.test(name)) errors.push("Name must be 3-100 letters.");
        if (!isValidEmail(email)) errors.push("Please enter a valid email.");
        if (password.length < 6) errors.push("Password must be at least 6 characters.");

        if (!showFormErrors(studentForm, errors)) event.preventDefault();
    });
}

/* ---------- Admin: issue book (student profile & direct issue) ---------- */
["issueForm", "directIssueForm"].forEach(function (formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    form.addEventListener("submit", function (event) {
        const errors = [];
        const selectEl = form.querySelector('select[name="book_id"]');
        const dateEl = form.querySelector('input[type="date"]');
        const today = localTodayStr();

        if (selectEl && !selectEl.value) errors.push("Please select a book.");
        if (!dateEl || !dateEl.value || dateEl.value < today) errors.push("Due date must be today or later.");

        if (!showFormErrors(form, errors)) event.preventDefault();
    });
});

/* ---------- Confirm dialogs (return, delete, mark paid) ---------- */
document.querySelectorAll(".confirm-form").forEach(function (form) {
    form.addEventListener("submit", function (event) {
        if (!confirm(form.dataset.confirm || "Are you sure?")) {
            event.preventDefault();
        }
    });
});

/* ---------- Hide flash messages after a few seconds ---------- */
document.querySelectorAll(".flash-success").forEach(function (msg) {
    setTimeout(function () {
        msg.style.display = "none";
    }, 5000);
});
