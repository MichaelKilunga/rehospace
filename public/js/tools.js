/* RehoSpace free tools: the sums (tested in tests/js) and the small forms around them. Everything runs on the visitor's phone. */
(function (root) {
    "use strict";

    var GSM = "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    var GSM2 = "^{}\\[~]|€";

    var calc = {
        /** Cost and selling price of one item. markup = % of cost, margin = % of price. */
        profit: function (cost, price, expenses) {
            if (!(cost > 0) || !(price > 0)) { return null; }
            var p = price - cost;
            return { profit: p, markup: p / cost * 100, margin: p / price * 100,
                cover: expenses > 0 && p > 0 ? Math.ceil(expenses / p - 1e-9) : null };
        },
        priceFor: function (cost, markup) { return cost > 0 && markup >= 0 ? cost * (1 + markup / 100) : null; },

        /** What will not be sold before the expiry date, and the money in it. */
        expiry: function (qty, cost, perDay, days) {
            var left = Math.max(0, qty - Math.max(0, perDay) * Math.max(0, days));
            return { left: left, loss: left * cost, perDayNeeded: days > 0 ? Math.ceil(qty / days) : null };
        },

        /** Presumptive income tax, Finance Act 2026: 4% of turnover over 11m and up to 200m a year, resident individuals. */
        presumptive: function (turnover) {
            if (!(turnover >= 0)) { return null; }
            if (turnover <= 11000000) { return { band: "below" }; }
            if (turnover > 200000000) { return { band: "above" }; }
            return { band: "in", tax: turnover * 0.04 };
        },

        /** SMS length the way networks count it (same rules as App\Support\SmsText). */
        sms: function (text) {
            var chars = Array.from(text), gsm = chars.every(function (c) { return GSM.indexOf(c) !== -1 || GSM2.indexOf(c) !== -1; });
            var n = gsm ? chars.reduce(function (s, c) { return s + (GSM2.indexOf(c) !== -1 ? 2 : 1); }, 0) : chars.length;
            var one = gsm ? 160 : 70, many = gsm ? 153 : 67;
            return { gsm: gsm, length: n, parts: n === 0 ? 0 : n <= one ? 1 : Math.ceil(n / many), odd: gsm ? [] : chars.filter(function (c, i) { return GSM.indexOf(c) === -1 && GSM2.indexOf(c) === -1 && chars.indexOf(c) === i; }) };
        },

        /** Deposit now, the rest in n payments: rounded up to the step, the last one is what remains. */
        plan: function (total, deposit, n, start, every, step) {
            if (!(total > 0) || !(n >= 1) || deposit < 0 || deposit >= total || !start) { return null; }
            var rest = total - deposit, each = Math.ceil(rest / n / step - 1e-9) * step, out = [], i = 0;
            while (rest > 0 && i < n) {
                var pay = Math.min(each, rest);
                out.push({ date: calc.addTime(start, i, every), amount: pay });
                rest -= pay;
                i++;
            }
            return out;
        },
        /** start is "YYYY-MM-DD". Months keep the day where it exists (31 Jan, 28 Feb, 31 Mar). */
        addTime: function (start, i, every) {
            var p = start.split("-").map(Number), d;
            if (every === "week") { d = new Date(Date.UTC(p[0], p[1] - 1, p[2] + 7 * i)); }
            else {
                var last = new Date(Date.UTC(p[0], p[1] + i, 0)).getUTCDate();
                d = new Date(Date.UTC(p[0], p[1] - 1 + i, Math.min(p[2], last)));
            }
            return d.toISOString().slice(0, 10);
        },

        receipt: function (items, paid) {
            var sum = items.reduce(function (s, x) { return s + (x.qty || 0) * (x.price || 0); }, 0);
            return { total: sum, due: Math.max(0, sum - (paid || 0)), change: Math.max(0, (paid || 0) - sum) };
        }
    };
    if (typeof module !== "undefined" && module.exports) { module.exports = calc; return; }

    // ------------------------------------------------------------------ the page
    var box = document.querySelector("[data-tool]");
    if (!box) { return; }
    var kind = box.getAttribute("data-tool"), T = JSON.parse(box.getAttribute("data-text")), out = box.querySelector("[data-out]");
    var sw = document.documentElement.lang === "sw";
    var cur = box.querySelector("[data-cur]");
    try { if (cur && localStorage.getItem("rs-cur")) { cur.value = localStorage.getItem("rs-cur"); } } catch (e) {}
    function money(n) { return (cur ? cur.value : "TZS") + " " + Math.round(n).toLocaleString("en-US"); }
    function val(name) { var el = box.querySelector("[name='" + name + "']"); return el ? el.value.trim() : ""; }
    function num(name) { return parseNum(val(name)); }
    function parseNum(s) { var n = parseFloat(String(s).replace(/[,\s]/g, "")); return isFinite(n) ? n : NaN; }
    function pct(n) { return (Math.round(n * 10) / 10).toLocaleString("en-US") + "%"; }
    function day(s) { var p = s.split("-"); return +p[2] + " " + T.months[+p[1] - 1] + " " + p[0]; }
    function fill(s, o) { return s.replace(/\{(\w+)\}/g, function (_, k) { return o[k]; }); }
    var result = "";

    /** lines: [label, value, strong?]. Text only, nothing is written as HTML. */
    function show(lines, note, tone) {
        out.textContent = "";
        out.className = "tool-out" + (tone ? " " + tone : "");
        lines.forEach(function (l) {
            var row = document.createElement("div"), a = document.createElement("span"), b = document.createElement("strong");
            a.textContent = l[0]; b.textContent = l[1]; row.className = l[2] ? "big" : "";
            row.appendChild(a); row.appendChild(b); out.appendChild(row);
        });
        if (note) { var p = document.createElement("p"); p.textContent = note; out.appendChild(p); }
        result = lines.map(function (l) { return l[0] + ": " + l[1]; }).join("\n");
        out.hidden = !lines.length && !note;
        box.querySelectorAll("[data-after]").forEach(function (x) { x.hidden = !lines.length; });
        var keep = document.querySelector("#lead [name='result']");
        if (keep) { keep.value = result.slice(0, 900); }
    }
    function rows() {
        return Array.prototype.map.call(box.querySelectorAll("[data-row]"), function (r) {
            var o = {}; r.querySelectorAll("[data-f]").forEach(function (i) { o[i.getAttribute("data-f")] = i.type === "text" && !i.inputMode.match(/decimal|numeric/) ? i.value.trim() : parseNum(i.value); }); return o;
        });
    }

    var run = {
        profit: function () {
            var cost = num("cost"), price = num("price"), mk = num("markup");
            if (document.activeElement && document.activeElement.name === "markup" && cost > 0 && mk >= 0) {
                price = Math.round(calc.priceFor(cost, mk)); box.querySelector("[name='price']").value = price;
            }
            var r = calc.profit(cost, price, num("expenses"));
            if (!r) { return show([]); }
            var l = [[T.profit, money(r.profit), true], [T.markup, pct(r.markup)], [T.margin, pct(r.margin)]];
            if (r.cover) { l.push([T.cover, r.cover.toLocaleString("en-US")]); }
            show(l, r.profit <= 0 ? T.loss : T.note, r.profit <= 0 ? "bad" : "");
        },
        expiry: function () {
            var loss = 0, l = [];
            rows().forEach(function (x, i) {
                if (!(x.qty > 0) || !(x.cost > 0) || !(x.days >= 0)) { return; }
                var r = calc.expiry(x.qty, x.cost, x.sales || 0, x.days);
                loss += r.loss;
                l.push([x.name || T.item + " " + (i + 1), r.left > 0 ? fill(T.left, { n: Math.round(r.left).toLocaleString("en-US"), m: money(r.loss), d: r.perDayNeeded || x.qty }) : T.fine]);
            });
            if (!l.length) { return show([]); }
            l.unshift([T.total, money(loss), true]);
            show(l, loss > 0 ? T.note : T.good, loss > 0 ? "bad" : "");
        },
        tax: function () {
            var t = num("turnover"); if (val("per") === "month") { t *= 12; }
            var r = calc.presumptive(t);
            if (!r) { return show([]); }
            if (r.band !== "in") { return show([[T.turnover, money(t), true]], T[r.band]); }
            show([[T.tax, money(r.tax), true], [T.turnover, money(t)], [T.month, money(r.tax / 12)]], T.note);
        },
        sms: function () {
            var r = calc.sms(val("text")), people = num("people"), price = num("price");
            if (!r.parts) { return show([]); }
            var l = [[T.parts, r.parts, true], [T.length, r.length + " / " + (r.gsm ? (r.parts > 1 ? 153 * r.parts : 160) : (r.parts > 1 ? 67 * r.parts : 70))]];
            if (people > 0) { l.push([T.all, (people * r.parts).toLocaleString("en-US")]); }
            if (people > 0 && price > 0) { l.push([T.cost, money(people * r.parts * price)]); }
            show(l, r.gsm ? (r.parts > 1 ? T.long : "") : fill(T.odd, { c: r.odd.slice(0, 5).join(" ") }));
        },
        fees: function () {
            var p = calc.plan(num("total"), num("deposit") || 0, Math.min(24, Math.round(num("times"))), val("start"), val("every"), cur && cur.value === "KES" ? 100 : 1000);
            if (!p) { return show([]); }
            var l = [], who = val("who");
            if (num("deposit") > 0) { l.push([T.deposit, money(num("deposit"))]); }
            p.forEach(function (x, i) { l.push([(i + 1) + ". " + day(x.date), money(x.amount)]); });
            l.push([T.total, money(num("total")), true]);
            show(l, T.note);
            result = (who ? fill(T.hello, { n: who }) + "\n" : "") + result;
        },
        receipt: function () {
            var items = rows().filter(function (x) { return x.name && x.qty > 0 && x.price >= 0; });
            if (!items.length || !val("shop")) { return show([]); }
            var paid = num("paid") || 0, r = calc.receipt(items, paid), l = items.map(function (x) { return [x.name + " × " + x.qty.toLocaleString("en-US"), money(x.qty * x.price)]; });
            l.push([T.total, money(r.total), true]);
            if (paid) { l.push([T.paid, money(paid)]); }
            if (paid && r.due) { l.push([T.due, money(r.due)]); }
            if (r.change && val("type") === "receipt") { l.push([T.change, money(r.change)]); }
            show(l, T.note);
            result = "*" + val("shop") + "*\n" + T.types[val("type")] + " " + val("no") + "\n" + day(val("date")) + (val("customer") ? "\n" + T.customer + ": " + val("customer") : "") + "\n\n" + result + (val("contact") ? "\n\n" + val("contact") : "");
        }
    };

    /** The receipt as a picture, so it can be sent on WhatsApp or saved. */
    function picture() {
        var lines = result.replace(/\*/g, "").split("\n"), W = 720, H = 130 + lines.length * 40 + 60;
        var c = document.createElement("canvas"); c.width = W; c.height = H;
        var g = c.getContext("2d"); g.fillStyle = "#fff"; g.fillRect(0, 0, W, H); g.fillStyle = "#3B1D6E"; g.fillRect(0, 0, W, 14);
        g.fillStyle = "#1C1530"; g.font = "700 38px Poppins, Arial, sans-serif"; g.fillText(lines[0], 40, 76, W - 80);
        g.font = "26px Inter, Arial, sans-serif";
        lines.slice(1).forEach(function (t, i) {
            var y = 124 + i * 40, at = t.lastIndexOf(": ");
            if (at > 0 && /\d$/.test(t) && i > 2) {
                g.textAlign = "left"; g.fillText(t.slice(0, at), 40, y, W - 330); g.textAlign = "right"; g.fillText(t.slice(at + 2), W - 40, y, 270); g.textAlign = "left";
            } else { g.fillText(t, 40, y, W - 80); }
        });
        return c;
    }

    box.addEventListener("input", function () { run[kind](); });
    box.addEventListener("change", function (e) {
        if (e.target === cur) { try { localStorage.setItem("rs-cur", cur.value); } catch (x) {} }
        run[kind]();
    });
    box.addEventListener("click", function (e) {
        var b = e.target.closest("button"); if (!b) { return; }
        if (b.hasAttribute("data-add")) {
            var all = box.querySelectorAll("[data-row]"), last = all[all.length - 1];
            if (all.length >= 20) { return; }
            var n = last.cloneNode(true); n.querySelectorAll("input").forEach(function (i) { i.value = ""; });
            last.parentNode.insertBefore(n, last.nextSibling); n.querySelector("input").focus();
        } else if (b.hasAttribute("data-del")) {
            if (box.querySelectorAll("[data-row]").length > 1) { b.closest("[data-row]").remove(); } else { b.closest("[data-row]").querySelectorAll("input").forEach(function (i) { i.value = ""; }); }
            run[kind]();
        } else if (b.hasAttribute("data-wa")) {
            window.open("https://wa.me/?text=" + encodeURIComponent(result + "\n\n" + T.made + " " + location.origin + location.pathname), "_blank", "noopener");
        } else if (b.hasAttribute("data-print")) { window.print(); }
        else if (b.hasAttribute("data-pic")) {
            picture().toBlob(function (blob) {
                var name = "rehospace-" + (val("no") || kind).replace(/[^A-Za-z0-9-]/g, "") + ".png", file;
                try { file = new File([blob], name, { type: "image/png" }); } catch (x) {}
                if (file && navigator.canShare && navigator.canShare({ files: [file] })) { navigator.share({ files: [file] }).catch(function () {}); return; }
                var a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click(); a.remove();
                setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000);
            });
        }
    });
    var d = box.querySelector("input[type=date]");
    if (d && !d.value) { var now = new Date(); d.value = now.getFullYear() + "-" + String(now.getMonth() + 1).padStart(2, "0") + "-" + String(now.getDate()).padStart(2, "0"); }
    run[kind]();
})(this);
