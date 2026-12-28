// npm run languages: every text of the pages needs a translation in every language file.
import fs from "node:fs";
import path from "node:path";
import { parse as parseVue } from "@vue/compiler-sfc";
import { parse, parseExpression } from "@babel/parser";

const root = path.resolve(import.meta.dirname, "..");
const LISTED = new Set(["title", "name", "label", "text", "button", "hint", "chart", "features", "thead", "months"]);
// Names of products and codes: the same in every language.
const SAME = /^[A-Z][a-z]+[A-Z][a-z]+$|^(Ubuntu|MySQL|PHP-FPM$|Pswd|\(UTC|GST Number|VAT ID)|^(Amazon Lightsail|Apache|Cashfree|Custom|DigitalOcean|Docker|Hetzner|Lemonsqueezy|Linode|MongoDB|Nginx|NodeJs|Node\.js|OLS|OpenLiteSpeed|Paypal|Razorpay|Redis|Stripe|Tfa|Vultr|ID|IP|URL|SMTP|CPU|RAM)$/;
// Texts the API sends in English only.
const FROM_API = ["Add wallet credits.", "Auto recharge wallet credits.", "Active", "Pending", "Banned", "Locked", "Installing", "Account", "Billing", "Technical", "Bug"];

const keys = new Map(FROM_API.map((key) => [key, "API"]));
const add = (key, file) => {
    if (/[A-Za-z]{2}/.test(key) && !SAME.test(key)) keys.set(key, keys.get(key) ?? path.relative(root, file));
};

function collect(node, file, listed = false, inComponent = false) {
    if (!node || typeof node !== "object") return;
    if (Array.isArray(node)) return node.forEach((item) => collect(item, file, listed));
    if (node.type === "StringLiteral" && listed) return /^[A-Z]/.test(node.value) && add(node.value, file);
    if (node.type === "CallExpression") {
        const called = node.callee.property?.name ?? node.callee.name;
        const [first] = node.arguments;
        if (["$t", "t", "$label"].includes(called) && first?.type === "StringLiteral") add(first.value, file);
        if (["$t", "t", "$label"].includes(called) && first?.type === "ConditionalExpression") collect(first, file, true);
    }
    if (node.type === "ImportDeclaration") return;
    for (const [property, value] of Object.entries(node)) {
        if (["loc", "extra", "errors", "comments", "tokens"].includes(property) || !value || typeof value !== "object") continue;
        if (node.type === "ObjectProperty" && property === "value") {
            const key = node.key.name ?? node.key.value;
            collect(value, file, LISTED.has(key) && !(key === "name" && (inComponent || file.includes(`${path.sep}router${path.sep}`))));
        } else if (node.type === "ExportDefaultDeclaration" && value.type === "ObjectExpression") {
            value.properties.forEach((item) => collect(item, file, false, true));
        } else if (node.type === "ReturnStatement" || node.type === "ObjectExpression" || node.type === "ConditionalExpression" || node.type === "LogicalExpression" || node.type === "ArrayExpression" || node.type === "SpreadElement" || node.type === "NewExpression" || node.type === "MemberExpression") {
            collect(value, file, listed && node.type !== "ObjectExpression" && property !== "test" && node.type !== "MemberExpression");
        } else {
            collect(value, file);
        }
    }
}

function template(node, file) {
    for (const prop of node.props ?? []) {
        if (prop.type === 6 && prop.name === "keypath") add(prop.value.content, file);
        if (prop.type === 7 && prop.exp?.content && !["for", "slot"].includes(prop.name)) expression(prop.exp.content, file);
        if (prop.type === 7 && prop.name === "for") expression(prop.exp.content.replace(/^.*?\s(in|of)\s/s, ""), file);
    }
    if (node.type === 5) expression(node.content.content, file);
    for (const child of node.children ?? []) template(child, file);
}

function expression(code, file) {
    try {
        collect(parseExpression(`(${code})`), file);
    } catch {
        collect(parse(code, { errorRecovery: true }).program, file);
    }
}

function read(dir) {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const file = path.join(dir, entry.name);
        if (entry.isDirectory()) read(file);
        else if (entry.name.endsWith(".vue")) {
            const { descriptor } = parseVue(fs.readFileSync(file, "utf8"));
            if (descriptor.template) template(descriptor.template.ast, file);
            const script = descriptor.script ?? descriptor.scriptSetup;
            if (script) collect(parse(script.content, { sourceType: "module" }).program, file);
        } else if (entry.name.endsWith(".js") && entry.name !== "language.js") {
            const before = new Set(keys.keys());
            collect(parse(fs.readFileSync(file, "utf8"), { sourceType: "module" }).program, file);
            if (!file.includes(`${path.sep}router${path.sep}`)) continue;
            // Page titles such as "Wallet | Billing" are translated part by part.
            for (const key of [...keys.keys()].filter((key) => !before.has(key))) {
                keys.delete(key);
                key.split(" | ").forEach((part) => add(part, file));
            }
        }
    }
}
read(root);

if (process.argv[2] === "list") {
    console.log(JSON.stringify(Object.fromEntries(keys), null, 1));
    process.exit();
}

const tokens = (text) => [...new Set(text.match(/\{\w+\}/g))].sort().join();
let problems = 0;
for (const name of fs.readdirSync(import.meta.dirname).filter((name) => name.endsWith(".json"))) {
    const messages = JSON.parse(fs.readFileSync(path.join(import.meta.dirname, name), "utf8"));
    const forms = name === "ru.json" ? 3 : 2;
    const wrong = [
        ...[...keys.keys()].filter((key) => !messages[key]).map((key) => `missing: ${key}`),
        ...Object.keys(messages).filter((key) => !keys.has(key)).map((key) => `not used: ${key}`),
        ...Object.entries(messages).filter(([key, text]) => tokens(key) !== tokens(text)).map(([key]) => `other {values}: ${key}`),
        ...Object.entries(messages).filter(([key, text]) => (key.includes(" | ") ? forms : 1) !== text.split(" | ").length).map(([key]) => `other number of forms: ${key}`),
    ];
    problems += wrong.length;
    console.log(`${name}: ${Object.keys(messages).length} texts, ${wrong.length} problems`);
    wrong.forEach((line) => console.log(`  ${line}`));
}
process.exit(problems ? 1 : 0);
