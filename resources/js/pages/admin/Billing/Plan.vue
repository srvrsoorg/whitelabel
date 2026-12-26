<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <template
    v-if="!cloudPlatForms.data.length && !refreshing"
  >
    <div class="text-sm p-3 rounded-md mb-5 bg-brand/10 text-brand-text">
      <p>
        <b class="font-medium">{{ $t("Note:") }}</b> {{ $t("You don’t have any cloud providers integrated yet. Please add one first, then you’ll be able to set up plans.") }}
      </p>
    </div>
  </template>
  <div class="xs:flex justify-between items-center gap-5">
    <div
      class="text-2xl flex items-center sm:whitespace-nowrap text-foreground font-semibold tracking-tight"
    >
      {{ $t("Cloud Providers") }}
    </div>

    <div class="flex flex-wrap gap-5 justify-end mt-2 xs:mt-0">
      <Button
        @click="openModal('create')"
        v-if="!isAllProviderSet">
        <span class="inline-flex"><Icon name="add" :size="20" /></span>
        <span>{{ $t("Add") }}</span>
      </Button>
      <div>
        <RefreshButton :loading="refreshing" @click="fetchCloudPlatforms()" />
      </div>
    </div>
  </div>
  <div class="h-full mt-5">
    <Table
      :head="cloudPlatForms.thead"
      v-if="cloudPlatForms.data && cloudPlatForms.data.length > 0"
    >
      <tr
        class="hover:bg-muted/50"
        v-for="providerData in cloudPlatForms.data"
        :key="providerData.id"
      >
        <td class="card-title py-3 px-4 pl-5">
          <div class="flex items-center gap-3">
            <img :src="CloudLogos[providerData.provider].logo" alt="" class="h-7 w-7 flex-shrink-0" />
            <span class="font-medium">{{ CloudLogos[providerData.provider].title }}</span>
          </div>
        </td>
        <td class="whitespace-nowrap py-3 px-4 text-center" v-if="$route.name === 'integrateCloudPlatForms'">
          {{ providerData.active_plans }}
        </td>
        <td class="whitespace-nowrap py-3 px-4 text-center" v-if="$route.name === 'integrateCloudPlatForms'">
          {{ providerData.plans_count }}
        </td>
        <td
          class="whitespace-nowrap text-center py-3 px-4"
          v-if="$route.name === 'integrateCloudPlatForms'"
        >
          <router-link
            :to="{
              name: 'setPlan',
              params: {
                id: providerData.id,
              },
            }"
          >
            <span
              class="inline-flex text-center rounded-md px-4 py-2 font-medium bg-brand text-brand-fg"
              >{{ $t("Set Plans") }}</span
            >
          </router-link>
        </td>
        <td
          class="whitespace-nowrap py-3 px-4"
        >
          <Switch
            @update:modelValue="toggle(providerData.id, $event)"
            v-model="providerData.visible"
            :class="[
              providerData.visible
                ? 'bg-brand'
                : 'bg-field',
              'relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
            ]"
          >
            <span class="sr-only">{{ $t("Active") }}</span>
            <span
              aria-hidden="true"
              :class="[
                providerData.visible ? 'translate-x-5' : 'translate-x-0',
                'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
              ]"
            />
          </Switch>
        </td>
        <td class="whitespace-nowrap py-3 px-4">
          <div class="flex items-center justify-center gap-3">
            <button
              v-tooltip="$t('Update')"
              @click="openModal('update', providerData)" class="btn-row w-8">
              <span class="inline-flex"><Icon name="edit_square" :size="20" /></span>
            </button>
            <button
              v-tooltip="$t('Delete')"
              @click="deleteCloud(providerData)" class="btn-row btn-row-danger w-8">
              <span class="inline-flex"><Icon name="delete" :size="20" /></span>
            </button>
          </div>
        </td>
      </tr>
    </Table>
    <template v-else>
      <TableSkeleton :head="cloudPlatForms.thead" v-if="refreshing" />
      <Table :head="cloudPlatForms.thead" v-else>
        <tr>
          <td
            :colspan="6"
            class="text-center whitespace-nowrap py-3 px-4"
          >
            {{ refreshing ? $t("Please wait...") : $t("No cloud providers yet") }}
          </td>
        </tr>
      </Table>
    </template>
  </div>

  <Modal
    :show="isOpenModal"
    :modelIcon="'cloud_download'"
    :modalTitle="modelTitle"
    :titleClass="'border-b text-xl'"
    @closeModal="closeModal"
  >
    <div v-if="modalType === 'update'">
      <span class="my-3 text-sm text-muted-fg">
        {{ $t("Are you sure you want to update the cloud platform integration?") }}
      </span>
      <p class="my-3 text-sm font-medium">
        {{ $t("Kindly verify that the provided key is for the same account. This update will affect all related services.") }}
      </p>
    </div>
    <div
      class="bg-brand/10 mt-5 text-brand-text text-sm px-4 py-2 rounded-md"
      v-if="createCloud.provider === 'digitalocean'"
    >
      <p>
        <b class="font-medium">{{ $t("Note:") }}</b> {{ $t("On fresh DigitalOcean accounts, API access is restricted until some activity occurs. Create a test server first. You can delete it after the API has been added successfully.") }}
      </p>
    </div>
    <div class="my-4">
      <label
        for="provider"
        class="block text-sm text-foreground font-medium"
      >
        <span
          class="required block font-medium leading-6 text-foreground"
        >
          {{ $t("Provider") }}
        </span>
      </label>
      <div class="mt-2">
        <select
          v-if="modalType === 'create'"
          v-model="createCloud.provider"
          name="provider"
          id="provider"
          class="field"
        >
          <option value="" disabled>{{ $t("Select a Provider") }}</option>
          <option
            :value="provider.value"
            v-for="provider in filterProvider"
            :key="provider.value"
            :disabled="providers.includes(provider.value)"
          >
            {{ provider.name }}
          </option>
        </select>

        <input
          v-if="modalType === 'update'"
          v-model="createCloud.provider"
          type="text"
          name="provider"
          id="provider"
          :readonly="modalType === 'update'"
          :class="{ readonly: modalType === 'update' }"
          class="field capitalize bg-muted"
          :placeholder="$t('Enter Provider Name')"
        />
      </div>
      <small
        id="provider_message"
        class="error_message text-danger text-xs"
      ></small>
    </div>
    <div class="my-4">
      <label
        for="access_key"
        class="block text-sm text-foreground font-medium"
      >
        <span
          class="required block font-medium leading-6 text-foreground"
        >
          {{ $t("Access Key") }}
        </span>
      </label>
      <div class="mt-2">
        <input
          v-model="createCloud.access_key"
          type="text"
          name="access_key"
          id="access_key"
          class="field"
          :placeholder="$t('Enter Access Key')"
        />
      </div>
      <small
        id="access_key_message"
        class="error_message text-danger text-xs"
      ></small>
    </div>
    <div class="my-4" v-if="createCloud.provider === 'lightsail'">
      <label
        for="access_secret"
        class="block text-sm text-foreground font-medium"
      >
        <span
          class="required block font-medium leading-6 text-foreground"
        >
          {{ $t("Access Secret") }}
        </span>
      </label>
      <div class="mt-2">
        <input
          v-model="createCloud.access_secret"
          type="text"
          name="access_secret"
          id="access_secret"
          class="field"
          :placeholder="$t('Enter Access Secret')"
        />
      </div>
      <small
        id="access_secret_message"
        class="error_message text-danger text-xs"
      ></small>
    </div>
    <div class="flex flex-wrap justify-end items-center gap-4">
      <button @click="closeModal" type="button" class="btn btn-neutral">
        {{ $t("Cancel") }}
      </button>
      <Button
        :disabled="processing || createCloud.provider===''"
        @click="cloudPlateForm">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : modalType === 'update' ? $t("Update") : $t("Add")  }}
      </Button>
    </div>
  </Modal>

  <Confirmation
    :show="openConfimationModel"
    :showLoader="showLoader"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    :confirmationTitle="$t('Delete Cloud Provider')"
    :btnBgColor="'bg-danger'"
    @confirm="deleteProvider"
    @closeModal="closeModal"
  >
    <template #icon>
      <span class="text-danger inline-flex"
        ><Icon name="cloud_download" :size="18" /></span>
    </template>
    <template v-slot:content>
      <span class="text-muted-fg text-sm"
        >{{ $t("Are you sure you want to delete {name} from the cloud service providers?", { name: providerData }) }}</span>
    </template>
  </Confirmation>
</template>
<script>
import { Switch } from "@headlessui/vue";
import CloudLogos from "@/CloudProviders";
export default {
  name: "Plan",
  components: { Switch },
  data() {
    return {
      breadcrumb: {
        icon: "rule_settings",
        pages: [
          {
            name: "Integrations",
          },
          {
            name: "Cloud Providers",
          },
        ],
      },
      CloudLogos: CloudLogos,
      pagination: null,
      pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        next_page_url: null,
        prev_page_url: null,
      },
      per_page: 10,
      isOpenModal: false,
      processing: false,
      modelTitle: "",
      modalType: "",
      visible: false,
      createCloud: {
        provider: "",
        access_key: "",
        access_secret: "",
      },
      cloudPlatForms: {
        thead: [
          {
            title: "Provider",
            classes: "pl-5 items-center font-medium",
          },
          {
            title: "Active Plans",
            classes: "text-center font-medium",
          },
          {
            title: "Total Plans",
            classes: "text-center font-medium",
          },
          {
            title: "Plans",
            classes: "text-center font-medium",
          },
          {
            title: "Active",
            classes: "items-center font-medium",
          },
          {
            title: "Actions",
            classes: "text-center font-medium",
          },
        ],
        data: [],
      },
      filterProvider: [
        {
          name: "Amazon Lightsail",
          value: "lightsail",
        },
        {
          name: "DigitalOcean",
          value: "digitalocean",
        },
        {
          name: "Vultr",
          value: "vultr",
        },
        {
          name: "Linode",
          value: "linode",
        },
        {
          name: "Hetzner",
          value: "hetzner",
        },
      ],
      pagination: null,
      refreshing: false,
      providerId: null,
      providerData: null,
      openConfimationModel: false,
      showLoader: false,
    };
  },
  computed: {
    providers() {
      return this.cloudPlatForms.data.map((provider) => provider.provider);
    },
    isAllProviderSet() {
      let providers = [
        "digitalocean",
        "hetzner",
        "linode",
        "vultr",
        "lightsail",
      ];
      const availableProviders = this.cloudPlatForms.data.map(
        (providerObj) => providerObj.provider
      );
      return providers.every((provider) =>
        availableProviders.includes(provider)
      );
    },
  },
  methods: {
    openModal(type, idData) {
      if (type === "create") {
        this.modelTitle = this.$t("Add Cloud Provider");
        this.createCloud.provider = "";
      } else if (type === "update") {
        this.modelTitle = this.$t("Update Cloud Provider");
        this.providerData = idData;
        this.providerId = idData.id;
        this.createCloud = { ...idData };
      }
      this.isOpenModal = true;
      this.modalType = type;
    },
    closeModal() {
      this.isOpenModal = false;
      this.openConfimationModel = false;
      this.showLoader = false;
      this.createCloud = {
        provider: "",
        access_key: "",
        access_secret: "",
      };
    },
    deleteCloud(data) {
      this.providerId = data.id;
      this.providerData = data.provider;
      this.openConfimationModel = true;
    },

    async fetchCloudPlatforms(page = "") {
      this.refreshing = true;
      let url = `/admin/cloud-providers`;
      if (page !== "") {
        url = `${url}?page=${page}`;
      }
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.cloudPlatForms.data = data.cloudProvider;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },

    handlePageChange(newPage) {
      this.getUsers(newPage);
    },
    handlePerPageChange() {
      this.getUsers(1);
    },

    async cloudPlateForm() {
      this.hideError();
      this.processing = true;
      await this.$axios
        .post(
          `/admin/cloud-providers?action=${this.modalType}`,
          this.createCloud
        )
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          this.fetchCloudPlatforms();
        })
        .catch(({ response }) => {
          if (response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
            this.closeModal();
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
    async deleteProvider() {
      this.showLoader = true;
      await this.$axios
        .delete(`/admin/cloud-providers/${this.providerId}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchCloudPlatforms();
          this.closeModal();
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
          this.closeModal();
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
    async toggle(id) {
      await this.$axios
        .patch(`/admin/cloud-providers/${id}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
  },

  mounted() {
    this.fetchCloudPlatforms();
  },
};
</script>
