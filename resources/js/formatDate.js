import { language } from "@/language";

const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
const two = (number) => String(number).padStart(2, "0");

// The API already sends dates in the user's timezone, so they are only rewritten here, never shifted.
function read(value) {
    const text = String(value).trim();
    const plain = text.match(/^(\d{4})-(\d\d)-(\d\d)(?:[ T](\d\d):(\d\d)(?::\d\d)?)?$/);
    if (plain) return [plain[1], plain[2], plain[3], plain[4], plain[5]];
    const dayFirst = text.match(/^(\d\d)-(\d\d)-(\d{4}) (\d\d):(\d\d)/);
    if (dayFirst) return [dayFirst[3], dayFirst[2], dayFirst[1], dayFirst[4], dayFirst[5]];
    const date = new Date(text.replace(/(\d)([AP]M)$/i, "$1 $2"));
    if (isNaN(date)) return null;
    return [date.getFullYear(), date.getMonth() + 1, date.getDate(), date.getHours(), date.getMinutes()];
}

export function formatDay(value) {
    if (!value) return "-";
    const parts = read(value);
    if (!parts) return value;
    if (language.value === "en") return `${Number(parts[2])} ${MONTHS[parts[1] - 1]} ${parts[0]}`;
    return new Intl.DateTimeFormat(language.value, { dateStyle: "medium", timeZone: "UTC" })
        .format(new Date(Date.UTC(parts[0], parts[1] - 1, parts[2])));
}

export function formatDate(value) {
    if (!value) return "-";
    const parts = read(value);
    if (!parts || parts[3] === undefined) return formatDay(value);
    return `${formatDay(value)}, ${two(parts[3])}:${two(parts[4])}`;
}
