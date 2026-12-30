export default {
    methods: {
        hideError() {
            $('small.error_message').hide()
        },

        displayError(error) {
            $.each(error.errors, function (key, value) {
                key = key.replaceAll(".", "_")
                $(`#${key}_message`).html(value[0]).fadeIn()
            })

        }
    }
}