import toast from '@/plugins/toast-notification'
import { formatDate, formatDay } from '@/formatDate'
import { formatPrice } from '@/language'

export default{
    data(){
        const siteSettings = window.siteSettings || {};
        const { logo, icon, favicon, color_code, app_name = 'ServerAvatar' } = siteSettings;

        return{
            siteSettings,
            logo: logo || null,
            icon: icon || null,
            favicon: favicon || null,
            color_code: color_code || '159C8C',
            app_name
        }
    },
    methods: {
        formatDate,
        formatDay,
        // The API stores 8.8.8.8 until the server has its own address.
        serverIp(server) {
            return server?.ip === '8.8.8.8' ? '' : server?.ip || '';
        },
        copyToClipboard(dataToCopy) {
            var $temp = $("<input>");
            $("body").append($temp);
            $temp.val(dataToCopy).select();
            document.execCommand("copy");
            $temp.remove();
            toast.info(this.$t('Copied to clipboard!'),{
                timeout: 2000,
                pauseOnFocusLoss: false,
                pauseOnHover: false,
            })
        },
        formatCurrency(amount, decimals = 3) {
            const customCurrencySymbol = window.siteSettings?.currency_symbol || '$';
            const num = Number(amount);
            if (isNaN(num)) return '-';
            const formattedAmount = formatPrice(num, {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            });
            const result = formattedAmount.replace(window.siteSettings?.currency, customCurrencySymbol).replace(/\s+/g, '');
            return result;
        },
        // The base amount is what is left after the discount.
        formatSubTotal({ base_amount, discount_amount }) {
            return this.formatCurrency(Number(base_amount) + Number(discount_amount || 0));
        },
        // Without a discount or tax, the subtotal is the total.
        hasParts({ discount_amount, tax_details, tax_detail }) {
            return Number(discount_amount) > 0 || (tax_details ?? tax_detail ?? []).length > 0;
        },
        formatMonthlyPrice(amount) {
            return this.formatCurrency(amount, 2);
        }
    }
}