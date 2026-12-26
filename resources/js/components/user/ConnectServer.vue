<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div v-if="fetchingProviders" role="status" :aria-label="$t('Loading')">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Create a Server") }}</h1>
    <div v-for="count in [5, 4, 4]" :key="count" class="panel mt-5 p-5">
      <Skeleton class="mb-4 h-5 w-36" />
      <div :class="['grid gap-4 sm:grid-cols-3', count === 5 ? '2xl:grid-cols-5' : 'xl:grid-cols-4']">
        <div v-for="n in count" :key="n" class="flex items-center gap-3 rounded-2xl border border-line p-4">
          <Skeleton class="h-8 w-8 flex-shrink-0" />
          <Skeleton class="w-24" />
        </div>
      </div>
    </div>
  </div>
  <div v-if="providerList.length > 0">
    <h1 class="text-2xl text-foreground mb-5 font-semibold tracking-tight">{{ $t("Create a Server") }}</h1>
    <div
      v-if="user"
      :class="[user.email_verified_at === null ? 'mb-8 ' : 'mb-0']"
    >
      <span
        v-if="user.email_verified_at === null"
        class="inline-block rounded-lg border border-warning/25 bg-warning/5 px-4 py-2.5 text-sm"
      >
        {{ $t("Please verify your email address to create a server.") }}
      </span>
    </div>
    <div class="panel mt-5 p-5" v-if="providerList.length > 1">
      <div v-if="user">
        <h2 class="mb-4 text-[15px] font-semibold tracking-tight">{{ $t("Provider Selection") }}</h2>
        <RadioGroup
          v-model="server.provider"
          :disabled="user.email_verified_at === null"
        >
          <div class="grid gap-4 sm:grid-cols-3 2xl:grid-cols-5">
            <RadioGroupOption
              as="template"
              v-for="provider in providerList"
              :key="provider.id"
              :value="provider.provider"
              v-slot="{ checked }"
              :disabled="user.email_verified_at === null"
            >
              <div
                :class="[
                  'relative cursor-pointer rounded-2xl border p-4 outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand',
                  checked ? 'border-brand bg-brand/5' : 'border-line hover:border-muted-fg/50',
                  { 'cursor-not-allowed opacity-50': user.email_verified_at === null },
                ]"
              >
                <Icon
                  :name="checked ? 'radio_button_checked' : 'radio_button_unchecked'"
                  :size="18"
                  :class="['absolute right-3 top-3', checked ? 'text-brand-text' : 'text-muted-fg']"
                />
                <RadioGroupLabel as="div" class="flex items-center gap-3 pr-6">
                  <span class="flex h-8 w-8 flex-shrink-0 items-center justify-center">
                    <img v-if="cloudLogos" :src="cloudLogos[provider.provider].logo" alt="" class="h-8 w-8 object-contain" />
                  </span>
                  <span class="text-sm font-medium capitalize">{{ cloudLogos[provider.provider].title }}</span>
                </RadioGroupLabel>
              </div>
            </RadioGroupOption>
          </div>
        </RadioGroup>
        <small
          id="provider_message"
          class="error_message text-danger text-xs"
        ></small>
      </div>
    </div>
    
    <div class="panel mt-5 p-5" v-if="server.provider && providerList.length > 0"
    >
      <div v-if="server.provider && providerList.length > 0">
        <h2 class="mb-4 text-[15px] font-semibold tracking-tight">{{ $t("Tech Stack") }}</h2>
        <RadioGroup v-model="server.web_server">
          <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <RadioGroupOption
              as="template"
              v-for="service in services"
              :key="service.id"
              :value="service.value"
              v-slot="{ checked }"
            >
              <div
                :class="[
                  'relative cursor-pointer rounded-2xl border p-4 outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand',
                  checked ? 'border-brand bg-brand/5' : 'border-line hover:border-muted-fg/50',
                ]"
              >
                <Icon
                  :name="checked ? 'radio_button_checked' : 'radio_button_unchecked'"
                  :size="18"
                  :class="['absolute right-3 top-3', checked ? 'text-brand-text' : 'text-muted-fg']"
                />
                <RadioGroupLabel as="div" class="flex items-center gap-3">
                  <span class="flex h-8 w-8 flex-shrink-0 items-center justify-center">
                    <img :src="service.img" alt="" class="h-7 w-7 object-contain" />
                  </span>
                  <span class="font-medium">{{ $label(service.title) }}</span>
                  <Badge v-if="service.beta" :badgeTitle="$t('BETA')" />
                </RadioGroupLabel>
                <ul class="mt-3 space-y-1.5 text-sm text-muted-fg">
                  <li v-for="feature in service.features" :key="feature" class="flex items-center gap-2">
                    <Icon name="check" :size="14" class="text-brand-text" /> {{ $label(feature) }}
                  </li>
                </ul>
              </div>
            </RadioGroupOption>
          </div>
        </RadioGroup>
        <small
          id="web_server_message"
          class="error_message text-danger text-xs"
        ></small>

      </div>
    </div>
    <div class="panel mt-5 p-5" v-if="server.provider && providerList.length > 0"
    >
      <div>
        <h2 class="mb-4 text-[15px] font-semibold tracking-tight">{{ $t("OS Version") }}</h2>
        <RadioGroup v-model="server.version">
          <div class="grid gap-4 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
            <RadioGroupOption
              as="template"
              v-for="version in offeredVersions"
              :key="version.id"
              :value="version.value"
              v-slot="{ checked }"
            >
              <div
                :class="[
                  'relative cursor-pointer rounded-2xl border p-4 outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand',
                  checked ? 'border-brand bg-brand/5' : 'border-line hover:border-muted-fg/50',
                ]"
              >
                <Icon
                  :name="checked ? 'radio_button_checked' : 'radio_button_unchecked'"
                  :size="18"
                  :class="['absolute right-3 top-3', checked ? 'text-brand-text' : 'text-muted-fg']"
                />
                <RadioGroupLabel as="div" class="flex items-center gap-3 pr-6">
                  <img src="/logo/ubuntu.svg" alt="" class="h-7 w-7" />
                  <span class="text-sm font-medium">{{ version.title }}</span>
                </RadioGroupLabel>
              </div>
            </RadioGroupOption>
          </div>
        </RadioGroup>
        <small
          id="version_message"
          class="text-danger error_message text-xs"
        ></small>
      </div>
    </div>
    <div class="panel mt-5 p-5" v-if="server.provider && providerList.length > 0"
    >
      <div>
        <h2 class="mb-4 text-[15px] font-semibold tracking-tight">{{ $t("Location") }}</h2>
        <div
          v-if="server.provider && providerList.length > 0"
          class="grid gap-x-6 gap-y-4 sm:grid-cols-2"
        >
          <div>
            <div class="space-y-1.5">
              <div>
                <label
                  class="font-medium sm:text-nowrap text-sm required"
                  >{{ $t("Location") }}</label
                >
              </div>
              <div>
                <div v-if="server.provider">
                  <select
                    v-model="server.region"
                    id="region"
                    name="region"
                    :class="['field', { 'skeleton-field': fetchingRegions }]"
                    :disabled="fetchingRegions"
                  >
                    <option :value="null" selected>
                      {{ $t("Select a Server Location") }}
                    </option>
                    <option
                      v-for="region in selectRegion"
                      :key="region"
                      :value="region.value"
                    >
                      {{ region.name }}
                    </option>
                  </select>
                  <small
                    id="region_message"
                    class="error_message text-danger text-xs"
                  ></small>
                </div>
              </div>
            </div>
          </div>
          <div>
            <div
              v-if="selectPlan.length > 0 && server.provider === 'lightsail'"
              class="space-y-1.5"
            >
              <div>
                <label
                  class="font-medium sm:text-nowrap text-sm required"
                  >{{ $t("Availability Zone") }}</label
                >
              </div>
              <div>
                <div v-if="server.provider">
                  <select
                    v-model="server.availabilityZone"
                    id="availabilityZone"
                    name="location"
                    class="field"
                  >
                    <option :value="null" selected>
                      {{ $t("Select an availability zone") }}
                    </option>
                    <option
                      v-for="zone in selectAvailability"
                      :key="zone"
                      :value="zone.zoneName"
                    >
                      {{ zone.zoneName }}
                    </option>
                  </select>
                  <small
                    id="availabilityZone_message"
                    class="error_message text-danger text-xs"
                  ></small>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="panel mt-5 p-5" v-if="server.region !== null "
    >
      <div>
        <h2 class="mb-4 text-[15px] font-semibold tracking-tight">{{ $t("Plan Selection") }}</h2>
        <div class="gap-5 xl:grid xl:grid-cols-[14rem_minmax(0,1fr)]">
          <div>
            <perfectScrollbar
              v-if="server.region !== null && selectPlan.length > 0"
              class="max-h-[30rem]"
            >
              <RadioGroup v-model="server.plan" class="flex flex-wrap gap-1.5 xl:flex-col xl:pr-3">
                <RadioGroupLabel class="sr-only">{{ $t("Select a Plan") }}</RadioGroupLabel>
                <RadioGroupOption
                  as="template"
                  v-for="plan in selectPlan"
                  :key="plan"
                  :value="plan.name"
                  v-slot="{ checked }"
                >
                  <div
                    :class="[
                      'flex cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-brand',
                      checked ? 'border-brand bg-brand/5 text-brand-text' : 'border-line hover:bg-muted/60',
                    ]"
                  >
                    <Icon :name="checked ? 'radio_button_checked' : 'radio_button_unchecked'" />
                    {{ plan.name }}
                  </div>
                </RadioGroupOption>
              </RadioGroup>
            </perfectScrollbar>
            <div v-else-if="refreshing" class="space-y-1.5 xl:pr-3">
              <Skeleton v-for="n in 6" :key="n" class="h-10" />
            </div>
            <small id="plan_message" class="error_message text-xs text-danger"></small>
          </div>
          <div class="mt-5 xl:mt-0">
            <div v-if="newPlanList.length > 0">
              <Table
                :bodyHeight="'max-h-[30rem]'"
                :head="thead"
                :customClass="['!mt-0']"
                v-if="newPlanList[0] && newPlanList[0].list.length > 0"
              >
                <tr
                  :class="[
                    'text-foreground text-sm',
                    index !== 0 ? 'border-t' : '',
                    list.price > credits ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                    server.sizeSlug === list.slug ? 'bg-brand/10' : ''
                    ]"
                    v-for="(list, index) in newPlanList[0].list"
                    :key="list.slug"
                    v-tooltip="list.price > credits ? $t('You don\'t have enough credits for this plan.') : ''"
                    @click="SelectPalnRow(list)"
                    :disabled="list.price > credits"
                    >
                  <td
                    class="whitespace-nowrap py-3 px-4 pl-5 truncate"
                    v-if="
                      server.provider == 'hetzner' ||
                      server.provider == 'linode'
                    "
                  >
                    {{ list.label ? list.label : "-" }}
                  </td>
                  <td class="whitespace-nowrap pl-5 px-4 py-3">
                    {{ list.cpu_core }}
                  </td>
                  <td class="whitespace-nowrap px-4 py-3">
                    {{ (list.ram_size_in_mb / 1024).toFixed(1) }} GB
                  </td>
                  <td class="whitespace-nowrap px-4 py-3">
                    {{ list.disk_size_in_gb }} GB
                  </td>
                  <td class="whitespace-nowrap px-4 py-3">
                    {{ (list.bandwidth * 0.001).toFixed(1) }} TB
                  </td>
                  <td class="whitespace-nowrap px-4 py-3">
                    {{ $t("{price} / month", { price: formatMonthlyPrice(list.price) }) }}
                  </td>               
                  <td class="text-center px-4 py-3">
                    <RadioGroup v-model="server.sizeSlug">
                        <RadioGroupOption
                            as="template"
                            :value="list.slug"
                            :disabled="list.price > credits"
                            v-slot="{ checked, disabled }"
                        >
                            <div
                              :class="[
                                'btn !h-8',
                                checked ? 'btn-brand' : 'btn-neutral',
                                disabled ? 'cursor-not-allowed opacity-50' : 'cursor-pointer',
                              ]"
                            >
                              <RadioGroupLabel as="span">{{ checked ? $t("Selected") : $t("Select") }}</RadioGroupLabel>
                            </div>
                        </RadioGroupOption>
                    </RadioGroup>
                  </td>
                </tr>
              </Table>
              <small
              id="sizeSlug_message"
              class="error_message text-danger text-xs"
              ></small>
            </div>
            <template v-else>
              <TableSkeleton class="!mt-0" :head="thead" v-if="refreshing" />
              <Table :head="thead" :customClass="['!mt-0']" v-else>
                <tr>
                  <td
                    colspan="6"
                    class="text-center text-sm whitespace-nowrap py-3 px-4"
                  >
                    {{ refreshing ? $t("Please wait...") : $t("No plans found") }}
                  </td>
                </tr>
              </Table>
            </template>
          </div>
        </div>
      </div>
    </div>
    <div class="panel mt-5 p-5" v-if="server.region !== null && selectPlan.length > 0"
    >
      <div v-if="server.provider && providerList.length > 0">
        <h2 class="mb-4 text-[15px] font-semibold tracking-tight">{{ $t("Basic Server Information") }}</h2>
        <div
          v-if="server.provider && providerList.length > 0"
          class="grid gap-x-6 gap-y-4 sm:grid-cols-2"
        >
          <div>
            <div class="space-y-1.5">
              <div>
                <label
                  class="font-medium sm:text-nowrap text-sm required"
                  >{{ $t("Server Name") }}</label
                >
              </div>

              <div>
                <input
                  v-model="server.name"
                  type="text"
                  name="server"
                  id="name"
                  class="field"
                  :placeholder="$t('Enter Server Name')"
                />

                <small
                  id="name_message"
                  class="error_message text-danger text-xs"
                ></small>
              </div>
            </div>
          </div>
          <div>
            <div
              v-if="selectPlan.length > 0 && server.provider === 'linode'"
              class="space-y-1.5"
            >
              <div>
                <label
                  class="font-medium sm:text-nowrap text-sm required"
                  >{{ $t("Root Password") }}</label
                >
              </div>
              <div>
                <div>
                  <div class="relative">
                    <input
                      id="password"
                      name="password"
                      :type="showPassword ? 'text' : 'password'"
                      placeholder="Pswd@135#79"
                      v-model="server.linode_root_password"
                      :class="{ 'tracking-widest': !showPassword }"
                      class="field placeholder:tracking-normal"
                    />
                    <PasswordVisibility
                      :showPassword="showPassword"
                      @toggle="showPassword = !showPassword"
                    />
                  </div>
                </div>
                <p class="text-[11px] text-foreground">
                  {{ $t("Note: Create a strong password with a mix of uppercase and lowercase letters, numbers, and symbols. Avoid dictionary words, repeated characters (aaa), sequences (abcd), and common patterns (qwerty).") }}
                </p>
                <small
                  id="linode_root_password_message"
                  class="text-danger error_message text-xs"
                ></small>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div
      class="my-5 flex justify-end"
      v-if="server.provider && providerList.length > 0 && server.region !== null && selectPlan.length > 0"
    >
      <div v-if="user">
        <div
          v-if="user.email_verified_at === null"
          v-tooltip="
            $t('Please verify your email address to create a server.')
          "
        >
          <Button :disabled="user.email_verified_at === null">
            <Icon v-if="processing" name="spinner" class="animate-spin" />
            {{ processing ? $t("Please wait...") : $t("Create Server") }}
          </Button>
        </div>
        <Button :disabled="processing" @click="createServer" v-else>
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Create Server") }}
        </Button>
      </div>
    </div>
  </div>
  <template v-else>
    <CloudPlatformInfo v-if="!fetchingProviders" />
  </template>
</template>

<script>
import {
  RadioGroup,
  RadioGroupDescription,
  RadioGroupLabel,
  RadioGroupOption,
  Switch,
} from "@headlessui/vue";
import { CheckCircleIcon } from "@heroicons/vue/20/solid";
import CloudLogo from "@/CloudProviders.js";
import Service from "@/Services.js";
import { mapState } from "pinia";
import { useAuthStore } from "@/store/auth";
import CloudPlatformInfo from "@/components/CloudPlatformInfo.vue";
export default {
  components: {
    RadioGroup,
    RadioGroupLabel,
    RadioGroupDescription,
    RadioGroupOption,
    CheckCircleIcon,
    Switch,
    CloudPlatformInfo,
  },
  computed: {
    offeredVersions() {
      const offered = this.providerList.find(({ provider }) => provider === this.server.provider)?.ubuntu_versions;
      return offered ? this.selectVersion.filter(({ value }) => offered.includes(value)) : this.selectVersion;
    },
    ...mapState(useAuthStore, ["user"]),
    credits() {
      if (this.user) {
        return parseFloat(this.user.credits);
      }
    },
  },
  data() {
    return {
      breadcrumb: {
        title: "Servers",
        icon: "dns",
        pages: [{ name: "Create" }],
      },
      server: {
        provider: '',
        region: null,
        plan: null,
        web_server: "apache2",
        sizeSlug: "",
        price: "",
        name: "",
        availabilityZone: "",
        linode_root_password: "",
        version: "24",
        ssh_key: 0,
        add_public_key: "",
      },
      fetchingProviders: true,
      fetchingRegions: false,
      processing: false,
      showPassword: false,
      cloudLogos: CloudLogo,
      Services: Service,
      refreshing: false,
      pagination: null,
      providerId: null,
      providerList: [],
      selectRegion: [],
      selectPlan: [],
      newPlanList: [],
      selectAvailability: [],
      thead: [
        {
          title: "Core(s)",
          classes: "pl-5",
        },
        {
          title: "Memory",
          classes: "",
        },
        {
          title: "Storage",
          classes: "",
        },
        {
          title: "Bandwidth",
          classes: "",
        },
        {
          title: "Price",
          classes: "",
        },
        {
          title: "  ",
        },
      ],
      selectVersion: [
        { title: "Ubuntu 22.04", value: "22" },
        { title: "Ubuntu 24.04", value: "24" },
        { title: "Ubuntu 26.04", value: "26" },
      ],
      services: [
        {
          id: 1,
          title: "Apache",
          features: ["Multiple PHP versions", "PHP-FPM Configuration", "MySQL/MariaDB", "Redis"],
          value: "apache2",
          img: "/service/apache.svg",
        },
        {
          id: 2,
          title: "Nginx",
          features: ["Multiple PHP versions", "PHP-FPM Configuration", "MySQL/MariaDB", "Redis"],
          value: "nginx",
          img: "/service/nginx.svg",
        },
        {
          id: 3,
          title: "OLS",
          features: ["OpenLiteSpeed", "Multiple PHP versions", "MySQL/MariaDB", "Redis"],
          value: "openlitespeed",
          img: "/logo/ols.svg",
        },
        {
          id: 4,
          title: "Node Stack",
          features: ["Nginx", "MongoDB", "Redis"],
          beta: true,
          img: "/svg/node.svg",
          value: "mern",
        },
      ],
    };
  },

  watch: {
    "server.plan"(Val) {
      if (Val) {
        this.server.sizeSlug = "";
        let list = this.selectPlan.filter((name) => {
          return name.name === Val;
        });
        this.newPlanList = list;
        this.server.price = list[0].price;
      }
    },
    "server.provider"(Val) {
        this.server.web_server = 'apache2';
        this.server.version = '24';
        this.server.region = null;
        this.server.plan = null;
        this.server.sizeSlug = '';
        this.server.name = '';
        this.server.availabilityZone = '';
        this.server.linode_root_password = '';    
        this.selectRegion = [];
        this.selectPlan = [];
        this.newPlanList = [];
        this.selectAvailability = [];
        
        this.providerList.find((provider) => {
        if (provider.provider === Val) {
            this.providerId = provider.id;
        }
        });
        
        this.setTableHeader();
        this.fetchRegion();
  },

    "server.region"(Val) {
      this.server.plan = null;
      this.selectPlan = [];
      this.newPlanList = [];
      this.selectAvailability = [];
      this.server.availabilityZone = null;
      if (this.server.provider === "lightsail" && Val) {
        this.fetchAvailabillity();
        this.fetchPlan();
      } else if (Val) {
        this.fetchPlan();
      }
    },
    "server.sizeSlug"(Val) {
      this.selectPlan.find((plan) => {
        if (plan.name === this.server.plan) {
          plan.list.find((value) => {
            if (value.slug === Val) {
              this.server.price = value.price;
            }
          });
        }
      });
    },
  },

  async mounted() {
    await this.getProviders();    
  },
  methods: {
    setTableHeader() {
      if (
        this.server.provider == "hetzner" ||
        this.server.provider == "linode"
      ) {
        let isAlreadyAdded = this.thead.find(
          (column) => column.title === "Name"
        );
        if (!isAlreadyAdded) {
          this.thead.splice(0, 0, { title: "Name", classes: "pl-5" });
        }
      } else {
        this.thead = this.thead.filter((column) => column.title !== "Name");
      }
    },
    SelectPalnRow(list) {
      if (list.price > this.credits) return;
      this.server.sizeSlug = list.slug;
    },
    async getProviders() {
      this.fetchingProviders = true;
      await this.$axios
        .get("/cloud-providers")
        .then(({ data }) => {
          this.providerList = data.cloud_providers;
          if(this.providerList.length === 1) {
            this.server.provider = this.providerList[0].provider;
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.fetchingProviders = false;
        });
    },
    async fetchRegion() {
      if (this.user.email_verified_at === null) {
        return;
      }
      const id = this.providerId;
      this.fetchingRegions = true;
      await this.$axios
        .get(`/cloud-providers/${id}/regions`)
        .then(({ data }) => {
          // A slow answer for a provider that was left must not replace the new one.
          if (id === this.providerId) this.selectRegion = data;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          if (id === this.providerId) this.fetchingRegions = false;
        });
    },

    async fetchPlan() {
      this.refreshing = true;
      await this.$axios
        .get(
          `/cloud-providers/${this.providerId}/sizes?region=${this.server.region}`
        )
        .then(({ data }) => {
          this.selectPlan = data.sizes;
          if (data.sizes.length > 0) {
            this.server.plan = data.sizes[0].name;
            this.server.price = data.sizes[0].price;
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },
    async fetchAvailabillity() {
      await this.$axios
        .get(
          `/cloud-providers/${this.providerId}/regions?region=${this.server.region}`
        )
        .then(({ data }) => {
          this.selectAvailability = data.region_zones;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        });
    },
    async createServer() { 
      this.processing = true;
      this.hideError();
      await this.$axios.post("/servers", this.server)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$router.push({
            name: "InstallationStatus",
            params: { server: data.server.id }
          });
        })
        .catch(({ response }) => {
          if(response.status === 422) {
            this.displayError(response.data);
          } else {
            this.$toast.error(response.data.message);
          }
        })
        .finally(() => {
          this.processing = false;
        });
    }
  },
};
</script>
