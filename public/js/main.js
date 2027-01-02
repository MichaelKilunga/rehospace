/* RehoSpace Enterprise — site scripts */
(function () {
    "use strict";

    // Scroll reveal animations
    if (typeof WOW === "function") { new WOW({ offset: 60, mobile: false }).init(); }

    // Sticky header shadow + back-to-top visibility
    var header = document.querySelector(".site-header");
    var backToTop = document.querySelector(".back-to-top");
    function onScroll() {
        var y = window.scrollY || document.documentElement.scrollTop;
        if (header) { header.classList.toggle("scrolled", y > 10); }
        if (backToTop) { backToTop.style.display = y > 400 ? "flex" : "none"; }
    }
    window.addEventListener("scroll", onScroll, { passive: true });
    onScroll();
    if (backToTop) {
        backToTop.addEventListener("click", function (e) {
            e.preventDefault();
            window.scrollTo({ top: 0, behavior: "smooth" });
        });
    }

    // Highlight the current page in the navigation (a page inside a dropdown lights up its parent too).
    // Works for both local files (about.html) and clean URLs (/about, /blog, /download)
    var path = (window.location.pathname.split("/").pop() || "index").toLowerCase().replace(/\.html$/, "");
    document.querySelectorAll(".navbar .nav-link:not(.dropdown-toggle), .navbar .dropdown-item").forEach(function (link) {
        var raw = link.getAttribute("href") || "";
        if (raw.indexOf("#") !== -1) { return; } // product anchors: the parent is enough
        var href = (raw.split("/").pop() || "index").toLowerCase().replace(/\.html$/, "");
        if (href === path) {
            link.classList.add("active");
            var drop = link.closest(".dropdown");
            if (drop) { drop.querySelector(".dropdown-toggle").classList.add("active"); }
        }
    });
    if (/\/blog(\/|$)/.test(window.location.pathname)) {
        document.querySelectorAll('.navbar a[href$="/blog"]').forEach(function (a) { a.classList.add("active"); });
    }

    // Collapse the mobile menu after clicking a link
    document.querySelectorAll(".navbar-collapse .nav-link:not(.dropdown-toggle), .navbar-collapse .dropdown-item").forEach(function (link) {
        link.addEventListener("click", function () {
            var collapse = document.getElementById("mainNav");
            if (collapse && collapse.classList.contains("show") && window.bootstrap) {
                bootstrap.Collapse.getOrCreateInstance(collapse).hide();
            }
        });
    });

    // Animated counters
    function animateCounter(el) {
        var target = parseInt(el.getAttribute("data-count"), 10) || 0;
        var suffix = el.getAttribute("data-suffix") || "";
        var duration = 1600, start = null;
        function stepFn(ts) {
            if (!start) { start = ts; }
            var p = Math.min((ts - start) / duration, 1);
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = Math.round(target * eased).toLocaleString() + suffix;
            if (p < 1) { requestAnimationFrame(stepFn); }
        }
        requestAnimationFrame(stepFn);
    }
    var counters = document.querySelectorAll("[data-count]");
    if (counters.length) {
        if ("IntersectionObserver" in window) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) { animateCounter(entry.target); io.unobserve(entry.target); }
                });
            }, { threshold: 0.4 });
            counters.forEach(function (c) { io.observe(c); });
        } else {
            counters.forEach(animateCounter);
        }
    }

    // Short product clips: play while on screen and pause when scrolled away. Visitors who
    // asked for reduced motion or data saving see the still frame until they tap play.
    var sw = (document.documentElement.lang || "en").toLowerCase() === "sw";
    var clips = document.querySelectorAll(".clip video");
    var calm = (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) ||
        !!(navigator.connection && navigator.connection.saveData);
    function play(video) { var p = video.play(); if (p && p.catch) { p.catch(function () {}); } }
    clips.forEach(function (video) {
        var box = video.parentNode;
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "clip-btn";
        btn.setAttribute("aria-label", (sw ? "Cheza au simamisha video: " : "Play or pause video: ") + (video.getAttribute("aria-label") || ""));
        box.appendChild(btn);
        btn.addEventListener("click", function () {
            if (video.paused) { video.userPaused = false; play(video); } else { video.userPaused = true; video.pause(); }
        });
        video.addEventListener("play", function () { box.classList.add("is-playing"); });
        video.addEventListener("pause", function () { box.classList.remove("is-playing"); });
    });
    if (clips.length && !calm && "IntersectionObserver" in window) {
        var clipObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) { if (!entry.target.userPaused) { play(entry.target); } } else { entry.target.pause(); }
            });
        }, { threshold: 0.5 });
        clips.forEach(function (video) { clipObserver.observe(video); });
    }

    // A one-time nudge next to the WhatsApp button, after the visitor has spent a moment on the site
    var hint = document.querySelector(".wa-hint");
    function hintSeen(set) {
        try { if (set) { sessionStorage.setItem("waHint", "1"); } return sessionStorage.getItem("waHint") === "1"; } catch (e) { return set; }
    }
    if (hint && !hintSeen(false)) {
        setTimeout(function () {
            if (hintSeen(false)) { return; }
            hint.hidden = false;
            hintSeen(true);
            setTimeout(function () { hint.hidden = true; }, 12000);
        }, 20000);
        hint.querySelector("button").addEventListener("click", function () { hint.hidden = true; hintSeen(true); });
    }

    // Phone bar: the WhatsApp message says which page the visitor is on; a page may name its own "start" link
    var waBar = document.querySelector(".m-bar .m-wa");
    if (waBar && path !== "index" && path !== "sw" && path !== "") {
        var page = document.title.split(/[|:]/)[0].trim();
        waBar.href = "https://wa.me/255745814072?text=" + encodeURIComponent(sw ? "Habari RehoSpace, natoka kwenye ukurasa: " + page + ". Nina swali." : "Hello RehoSpace, I am on the page: " + page + ". I have a question.");
    }
    var start = document.querySelector("[data-start]"), goBar = document.querySelector(".m-bar .m-go");
    if (start && goBar) { goBar.href = start.getAttribute("data-start"); goBar.textContent = start.getAttribute("data-start-label") || goBar.textContent; }

    // YouTube: our page shows a picture, the player loads only when tapped (saves data)
    document.addEventListener("click", function (e) {
        var a = e.target.closest ? e.target.closest("a[data-yt]") : null;
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
        e.preventDefault();
        var box = document.createElement("div");
        box.className = "ratio ratio-16x9";
        var f = document.createElement("iframe");
        f.src = "https://www.youtube-nocookie.com/embed/" + encodeURIComponent(a.getAttribute("data-yt")) + "?autoplay=1&rel=0";
        f.title = a.getAttribute("data-title") || "YouTube";
        f.allow = "autoplay; encrypted-media; picture-in-picture; fullscreen";
        f.allowFullscreen = true;
        f.referrerPolicy = "strict-origin-when-cross-origin";
        box.appendChild(f);
        a.parentNode.replaceChild(box, a);
        f.focus();
    });

    // Current year in footer
    document.querySelectorAll("[data-year]").forEach(function (el) { el.textContent = new Date().getFullYear(); });

    // Phones: the footer's link lists start folded, so the footer stays short.
    if (window.matchMedia && window.matchMedia("(max-width: 767.98px)").matches) {
        document.querySelectorAll(".foot-col[open]").forEach(function (d) { d.removeAttribute("open"); });
    }

    // Agent application form (/agents): posted to the hub, thank-you note shown in place
    document.querySelectorAll("[data-lead-form]").forEach(function (f) {
        var box = f.parentNode;
        var ok = box.querySelector("[data-lead-ok]");
        var err = box.querySelector("[data-lead-err]");
        if (/[?&]sent=1/.test(location.search) && ok) { ok.classList.remove("d-none"); f.classList.add("d-none"); }
        if (!window.fetch || !window.FormData) { return; }
        f.addEventListener("submit", function (e) {
            e.preventDefault();
            if (!f.checkValidity()) { f.classList.add("was-validated"); return; }
            var btn = f.querySelector("button[type=submit]");
            btn.disabled = true;
            fetch(f.action, { method: "POST", headers: { "Accept": "application/json" }, body: new FormData(f) })
                .then(function (r) { if (!r.ok) { throw r; } f.classList.add("d-none"); ok.classList.remove("d-none"); ok.scrollIntoView({ block: "center" }); })
                .catch(function () { btn.disabled = false; err.classList.remove("d-none"); });
        });
    });

    // Contact form: saved as a lead on the hub, then sent via WhatsApp or email
    var form = document.getElementById("contactForm");
    if (form) {
        var WA_NUMBER = "255745814072";
        var EMAIL = "info@rehospace.com";

        var L = sw
            ? { hello: "Habari RehoSpace,", name: "Jina", phone: "Simu", business: "Aina ya biashara", interest: "Ninavutiwa na", subject: "Ujumbe kutoka tovuti: " }
            : { hello: "Hello RehoSpace,", name: "Name", phone: "Phone", business: "Business type", interest: "Interested in", subject: "Website enquiry from " };

        function buildMessage() {
            var name = form.querySelector("#cName").value.trim();
            var phone = form.querySelector("#cPhone").value.trim();
            var business = form.querySelector("#cBusiness").value;
            var interest = form.querySelector("#cInterest").value;
            var message = form.querySelector("#cMessage").value.trim();
            return [
                L.hello,
                "",
                L.name + ": " + name,
                L.phone + ": " + phone,
                L.business + ": " + (business || "-"),
                L.interest + ": " + (interest || "-"),
                "",
                message
            ].join("\n");
        }

        // Keep a copy of every enquiry on our side too (best effort; WhatsApp or email still opens).
        function saveLead() {
            if (!window.fetch) { return; }
            var body = {
                source: "contact", lang: sw ? "sw" : "en",
                name: form.querySelector("#cName").value.trim(),
                phone: form.querySelector("#cPhone").value.trim(),
                business: form.querySelector("#cBusiness").value,
                product: form.querySelector("#cInterest").value,
                message: form.querySelector("#cMessage").value.trim()
            };
            try {
                fetch("/lead", { method: "POST", headers: { "Content-Type": "application/json", "Accept": "application/json" }, body: JSON.stringify(body), keepalive: true }).catch(function () {});
            } catch (e) {}
        }

        function validate() {
            if (!form.checkValidity()) {
                form.classList.add("was-validated");
                return false;
            }
            return true;
        }

        var waBtn = document.getElementById("sendWhatsApp");
        var mailBtn = document.getElementById("sendEmail");
        if (waBtn) {
            waBtn.addEventListener("click", function () {
                if (!validate()) { return; }
                saveLead();
                window.open("https://wa.me/" + WA_NUMBER + "?text=" + encodeURIComponent(buildMessage()), "_blank", "noopener");
            });
        }
        if (mailBtn) {
            mailBtn.addEventListener("click", function () {
                if (!validate()) { return; }
                saveLead();
                var subject = L.subject + form.querySelector("#cName").value.trim();
                window.location.href = "mailto:" + EMAIL + "?subject=" + encodeURIComponent(subject) + "&body=" + encodeURIComponent(buildMessage());
            });
        }
    }
})();
