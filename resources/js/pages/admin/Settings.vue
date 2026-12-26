<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Site Settings") }}</h1>
    <Button type="button" variant="neutral" class="max-[359px]:!px-2 max-[359px]:!text-[13px]" @click="askCopyBrand = true">
      <Icon name="cloud_download" /> {{ $t("Use my Whitelabel from ServerAvatar") }}
    </Button>
  </div>

  <section class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="settings" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Brand") }}</h2>
    </div>
    <div class="p-5">
      <div class="grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
        <div class="space-y-1.5">
          <label for="app_name" class="required text-sm font-medium">{{ $t("Product Name") }}</label>
          <input id="app_name" v-model="payload.app_name" type="text" class="field" :placeholder="$t('Enter Product Name')" />
          <small id="app_name_message" class="error_message text-xs text-danger"></small>
        </div>
        <div class="space-y-1.5">
          <label for="tag_line" class="required text-sm font-medium">{{ $t("Tagline") }}</label>
          <input id="tag_line" v-model="payload.tag_line" type="text" class="field" :placeholder="$t('Enter a tagline')" />
          <small id="tag_line_message" class="error_message text-xs text-danger"></small>
        </div>
        <div class="space-y-1.5">
          <span class="required text-sm font-medium">{{ $t("Brand Color") }}</span>
          <div class="skel flex h-9 items-center gap-2 rounded-lg border border-field px-2 text-sm">
            <ColorPicker v-model:pureColor="payload.color_code" format="hex" pickerType="Chrome" />
            <span class="font-mono">{{ payload.color_code }}</span>
          </div>
          <small id="color_code_message" class="error_message text-xs text-danger"></small>
        </div>
      </div>

      <ul class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <li v-for="image in images" :key="image.key" class="flex flex-col rounded-2xl border border-line">
          <div
            :class="[
              'flex h-24 items-center justify-center rounded-t-2xl border-b border-line p-3',
              image.dark ? 'bg-[#17191b]' : 'bg-white dark:bg-neutral-300',
            ]"
          >
            <img v-if="pictures[image.key]" :src="pictures[image.key]" :alt="$t(image.title)" class="max-h-full max-w-full object-contain" />
            <Skeleton v-else-if="loading" class="h-8 w-28" />
            <span v-else class="text-sm text-neutral-500">{{ $t("No picture") }}</span>
          </div>
          <div class="flex flex-1 flex-col p-3">
            <p class="text-sm font-medium">{{ $t(image.title) }}</p>
            <p class="mt-0.5 text-xs text-muted-fg">{{ $t(image.hint) }}</p>
            <div class="mt-auto flex flex-wrap gap-2 pt-3">
              <label class="btn btn-neutral !h-8 cursor-pointer !px-2.5">
                <Icon name="cloud_upload" /> {{ $t("Upload") }}
                <input
                  type="file"
                  class="sr-only"
                  accept=".png,.jpg,.jpeg,.ico"
                  :aria-label="$t('Upload {name}', { name: $t(image.title) })"
                  @change="choosePicture(image.key, $event)"
                />
              </label>
              <button
                v-if="pictures[image.key] && (image.dark || files[image.key])"
                type="button"
                class="btn btn-danger !h-8 !px-2.5"
                @click="removePicture(image.key)"
              >
                {{ $t("Remove") }}
              </button>
            </div>
            <small :id="`${image.key}_message`" class="error_message mt-1 text-xs text-danger"></small>
          </div>
        </li>
      </ul>
    </div>
  </section>

  <section class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="groups" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Organization") }}</h2>
    </div>
    <div class="grid items-center gap-x-6 gap-y-3 p-5 sm:grid-cols-2">
      <p class="text-sm text-muted-fg">{{ $t("All servers of this panel are created in this organization.") }}</p>
      <p v-if="matchingOrganization" class="flex h-9 items-center rounded-lg border border-line bg-muted px-3 text-sm">
        {{ matchingOrganization.name }}
      </p>
      <select v-else id="sa_org_id" v-model="payload.sa_org_id" :aria-label="$t('Organization')" class="field">
        <option v-for="organize in organization" :key="organize.id" :value="organize.id">{{ organize.name }}</option>
      </select>
      <small id="sa_org_id_message" class="error_message text-xs text-danger"></small>
    </div>
  </section>

  <section class="panel mt-5">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="manufacturing" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Advanced Settings") }}</h2>
    </div>
    <div class="grid gap-5 p-5 xl:grid-cols-2">
        <div class="space-y-1.5 xl:col-span-2 xl:max-w-md">
          <label for="analytics" class="text-sm font-medium">{{ $t("Google Analytics ID") }}</label>
          <input id="analytics" v-model="payload.analytics" type="text" class="field" :placeholder="$t('Enter Google Analytics ID')" />
          <small id="analytics_message" class="error_message text-xs text-danger"></small>
        </div>
        <div v-for="code in ['header', 'footer']" :key="code" class="min-w-0 space-y-1.5">
          <p class="text-sm font-medium">{{ code === "header" ? $t("Header Code") : $t("Footer Code") }}</p>
          <v-ace-editor
            v-model:value="payload[code]"
            lang="sh"
            :theme="appTheme.dark ? 'tomorrow_night' : 'tomorrow'"
            :options="{ showPrintMargin: false, fontSize: '14px' }"
            class="h-[260px] rounded-lg border border-field"
          />
          <small :id="`${code}_message`" class="error_message text-xs text-danger"></small>
        </div>
    </div>
  </section>

  <div class="mt-5 flex justify-end">
    <Button type="button" @click="openConfirmationModal">{{ $t("Save Settings") }}</Button>
  </div>

  <Confirmation
    @closeModal="closeModal"
    :show="openConfirmation"
    :showLoader="showLoader"
    :confirmationTitle="$t('Update Site Settings')"
    btnBgColor="bg-warning"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="saveSiteSettings"
  >
    <template #icon><Icon name="settings" :size="18" /></template>
    <template #content>
      <p class="text-sm">{{ $t("Are you sure you want to update the site settings?") }}</p>
      <p class="mt-3 text-sm text-muted-fg">
        {{ $t("These changes are visible to all your customers. Please check them before you continue.") }}
      </p>
    </template>
  </Confirmation>

  <Confirmation
    :show="askCopyBrand"
    :showLoader="copyingBrand"
    :confirmationTitle="$t('Use my Whitelabel from ServerAvatar')"
    btnBgColor="bg-warning"
    :submitBtnTitle="$t('Continue')"
    @confirm="copyBrand"
    @closeModal="askCopyBrand = false"
  >
    <template #icon><Icon name="cloud_download" :size="18" /></template>
    <template #content>
      <p class="text-sm">{{ $t("This replaces your name, logo and color here. Continue?") }}</p>
    </template>
  </Confirmation>
</template>
<script>
import { VAceEditor } from "vue3-ace-editor";
import ace from "ace-builds";
import { ColorPicker } from "vue3-colorpicker";
import "vue3-colorpicker/style.css";
import modeShUrl from "ace-builds/src-noconflict/mode-sh?url";
ace.config.setModuleUrl("ace/mode/sh", modeShUrl);

import lightThemeUrl from "ace-builds/src-noconflict/theme-tomorrow?url";
ace.config.setModuleUrl("ace/theme/tomorrow", lightThemeUrl);
import darkThemeUrl from "ace-builds/src-noconflict/theme-tomorrow_night?url";
ace.config.setModuleUrl("ace/theme/tomorrow_night", darkThemeUrl);
import { theme } from "@/theme";

import siteMixin from "@/mixins/siteSettings";

export default {
  name: "Settings",
  mixins: [siteMixin],
  components: {
    VAceEditor,
    ColorPicker,
  },
  data() {
    return {
      appTheme: theme,
      breadcrumb: {
        icon: "settings_applications",
        pages: [
          {
            name: "Site Settings",
          },
        ],
      },
      payload: {
        app_name: "",
        color_code: "159C8C",
        analytics: "",
        sa_org_id: "",
        tag_line: "",
        header: "",
        footer: "",
      },
      organization: [],
      images: [
        { key: "logo", title: "Brand Logo", hint: "For the light theme." },
        { key: "logo_dark", title: "Dark Logo", hint: "For the dark theme.", dark: true },
        { key: "icon", title: "Logo Icon", hint: "For the light theme." },
        { key: "icon_dark", title: "Dark Icon", hint: "For the dark theme.", dark: true },
        { key: "favicon", title: "Favicon", hint: "In the browser tab." },
      ],
      loading: true,
      processing: false,
      showLoader: false,
      organizationId: "",
    };
  },
  computed: {
    matchingOrganization() {
      return this.organization.find((org) => org.id == this.organizationId);
    }
  },
  async mounted() {
    await Promise.all([this.fetchSiteSetting(), this.fetchOrganization()]);
    this.loading = false;
  },
  methods: {
    async fetchSiteSetting() {
      await this.$axios
        .get("/site-setting")
        .then(({ data }) => {
          if (data) {
            this.organizationId = data.sa_org_id ? data.sa_org_id : null;
            this.payload.app_name = data.app_name;
            this.payload.sa_org_id = data.sa_org_id ? data.sa_org_id : null;
            this.payload.color_code = `#${data.color_code}`;
            this.images.forEach(({ key }) => {
              this.pictures[key] = data[key] == "null" ? null : data[key];
            });
            this.payload.tag_line = data.tag_line == null ? "" : data.tag_line;
            this.payload.analytics =
              data.analytics == "null" ? "" : data.analytics;
            this.payload.header = data.header == "null" ? "" : data.header;
            this.payload.footer = data.footer == "null" ? "" : data.footer;
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          (this.processing = false), (this.showLoader = false);
        });
    },
    async fetchOrganization() {
      await this.$axios
        .get("admin/get-organizations")
        .then(({ data }) => {
          this.organization = data.organizations;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
  },
};
</script>
