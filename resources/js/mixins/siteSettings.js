export default {
    data() {
        return {
            showLoader: false,
            openConfirmation: false,
            askCopyBrand: false,
            copyingBrand: false,
            // What the page shows, and the new files. A file of null removes the saved picture.
            pictures: {},
            files: {},
            saved: {},
        };
    },
    methods: {
        openConfirmationModal() {
            this.openConfirmation = true;
        },
        closeModal() {
            this.openConfirmation = false;
            this.showLoader = false;
        },
        choosePicture(key, event) {
            const file = event.target.files[0];
            event.target.value = "";
            if (!file) return;
            this.saved[key] ??= { url: this.pictures[key] };
            this.files[key] = file;
            this.pictures[key] = URL.createObjectURL(file);
        },
        removePicture(key) {
            // A new choice goes back to the saved picture first; only then is that one removed.
            if (this.files[key] instanceof File) {
                this.pictures[key] = this.saved[key].url;
                delete this.files[key];
                return;
            }
            this.pictures[key] = null;
            this.files[key] = null;
        },
        async copyBrand() {
            this.copyingBrand = true;
            await this.$axios
                .post("/admin/site-setting/copy-brand")
                .then(({ data }) => {
                    this.$toast[data.missing?.length ? "warning" : "success"](data.message);
                    setTimeout(() => location.reload(), data.missing?.length ? 4000 : 1000);
                })
                .catch(({ response }) => {
                    this.$toast.error(response?.data?.message ?? this.$t("Something went wrong. Please try again."));
                })
                .finally(() => {
                    this.copyingBrand = false;
                    this.askCopyBrand = false;
                });
        },

        // Save Site Settings
        async saveSiteSettings() {
            this.showLoader = true;
            this.hideError();

            var formData = new FormData();
            formData.append("app_name", this.payload.app_name);
            formData.append("analytics", this.payload.analytics);
            formData.append("tag_line", this.payload.tag_line);
            formData.append(
                "color_code",
                this.payload.color_code.replace("#", "")
            );
            formData.append("sa_org_id", this.payload.sa_org_id);

            if (this.$route.meta.isAdminPage) {
                formData.append("header", this.payload.header);
                formData.append("footer", this.payload.footer);
                formData.append("_method", "PATCH");
            }

            Object.entries(this.files).forEach(([key, file]) => {
                if (file) formData.append(key, file);
                else formData.append(`remove_${key}`, "1");
            });

            this.$axios
                .post("/admin/site-setting", formData, {
                    headers: {
                        "Content-Type": "multipart/form-data",
                    },
                })
                .then(({ data }) => {
                    this.closeModal();
                    this.$toast.success(data.message);
                    location.reload();
                })
                .catch(({ response }) => {
                    if (response !== undefined) {
                        const { status, data } = response;
                        this.closeModal();
                        if (status === 422) {
                            this.displayError(data);
                        } else {
                            this.$toast.error(data.message);
                        }
                    }
                })
        },
    },
};
