<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <PageLoading v-if="loading" />
  <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Set Plans") }}</h1>
  <section class="panel mt-5">
    <div class="panel-head">
      <img v-if="cloudProvider" :src="CloudLogos[cloudProvider.provider].logo" alt="" class="h-9 w-9 flex-shrink-0 object-contain" />
      <Skeleton v-else class="h-9 w-9" />
      <h2 v-if="cloudProvider" class="text-[15px] font-semibold tracking-tight">{{ CloudLogos[cloudProvider.provider].title }}</h2>
      <Skeleton v-else class="h-4 w-16" />
    </div>
    <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-2">
      <div>
        <label for="plan_region" class="block text-sm font-medium">{{ $t("Server Location") }}</label>
        <select id="plan_region" v-model="plans.region" class="field mt-1.5" @change="fetchSizes">
          <option value="" disabled>{{ $t("Select Server Location") }}</option>
          <option v-for="region in regions" :key="region.value" :value="region.value" :disabled="!region.available">
            {{ region.name }} {{ isInPlan(region.value) ? $t("(in Plan)") : "" }}
          </option>
        </select>
      </div>
      <div>
        <label for="plan_type" class="block text-sm font-medium">{{ $t("Server Instance Type") }}</label>
        <select id="plan_type" v-model="currentTab" class="field mt-1.5" :disabled="!sizes.length">
          <option v-for="size in sizes" :key="size.name" :value="size.name">{{ size.name }}</option>
        </select>
      </div>
    </div>
  </section>
  <Table v-if="sizes.length > 0" :head="thead" class="mt-5">
      <template #head="{ title }">
        <span v-if="title === amountTitle" class="flex items-center gap-1">
          {{ title }}
          <span class="text-muted-fg hover:text-foreground cursor-pointer inline-flex" v-tooltip="$t('This input field allows setting a custom price that users will be charged when they create a server. The value entered here will be shown to users instead of the actual provider price and will be used for billing purposes.')"><Icon name="info" :size="14" /></span>
        </span>
        <template v-else-if="title === 'Active'">
          <label for="toggleAllPlan" class="cursor-pointer">{{ $t("Active") }}</label>
          <input
            type="checkbox"
            id="toggleAllPlan"
            class="h-4 w-4 ml-2 cursor-pointer rounded border-line focus:ring-0"
            v-model="isAllVisibleChecked"
          />
        </template>
        <template v-else>{{ $label(title) }}</template>
      </template>
      <tr
        class="hover:bg-muted/50"
        v-for="(size, index) in sizeList"
        :key="size.slug"
      >
      <td
          class="whitespace-nowrap px-4 py-3"
          v-if="cloudProvider.provider == 'hetzner' || cloudProvider.provider == 'linode'"
        >
          {{ size.label ? size.label : "-" }}
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{ size.cpu_core }}
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{ (size.ram_size_in_mb / 1024).toFixed(1) }} GB
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{ size.disk_size_in_gb }} GB
        </td>

        <td class="whitespace-nowrap py-3 px-4">
          {{(size.bandwidth*0.001).toFixed(1) }} TB 
        </td>
        <td class="whitespace-nowrap px-4 py-3">
            {{ $t("{price} / month", { price: `${currency === 'EUR' ? '€' : '$'}${size.price}` }) }}
        </td>

        <td class="whitespace-nowrap px-4 py-3">
          <input
            type="text"
            :id="`amount_${index}`"
            v-model="size.amount"
            :aria-label="amountTitle"
            class="field w-32"
          />
        </td>

        <td class="px-4 py-3">
          <Switch
            v-model="size.is_visible"
            :class="[
              size.is_visible
                ? 'bg-brand'
                : 'bg-field',
              'relative inline-flex align-middle h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-0',
            ]"
          >
            <span class="sr-only">{{ $t("Active") }}</span>
            <span
              aria-hidden="true"
              :class="[
                size.is_visible ? 'translate-x-5' : 'translate-x-0',
                'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
              ]"
            />
          </Switch>
        </td>
      </tr>
    <template #pagination>
      <div class="flex flex-wrap items-center justify-between gap-4">
        <label for="toggleAllSizes" class="flex cursor-pointer items-center gap-2 text-sm font-medium">
          <input id="toggleAllSizes" v-model="isAllSizesVisibleChecked" type="checkbox" class="h-4 w-4 rounded border-line focus:ring-0" />
          {{ $t("Activate all sizes for {region}", { region: regions.find((r) => r.value === plans.region)?.name }) }}
        </label>
        <Button class="ml-auto" :disabled="processing" @click="save">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Save Settings") }}
        </Button>
      </div>
    </template>
  </Table>
  <TableSkeleton v-else-if="loading || refreshing" :head="thead" />
</template>

<script>
import CloudLogos from "@/CloudProviders";
import {
  Switch,
  RadioGroup,
  RadioGroupLabel,
  RadioGroupOption,
} from "@headlessui/vue";
import { CheckCircleIcon } from "@heroicons/vue/20/solid";

export default {
  name:"setPlan",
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
            path: { name: "integrateCloudPlatForms" }
          },
          {
            name: "Set Plans",
          },
        ],
      },
      CloudLogos: CloudLogos,
      cloudProvider: null,
      regions: [],
      sizes: [],
      plans: { region: "" },
      serverPlans: [],
      currentTab: "",
      loading: true,
      processing: false,
      refreshing: false,
      currency: 'USD',
      currencySymbol:'$'
    };
  },
  components: {
    CloudLogos,
    RadioGroup,
    RadioGroupLabel,
    RadioGroupOption,
    CheckCircleIcon,
    Switch,
  },
  computed: {
    amountTitle() {
      return this.$t("Amount ({currency})", { currency: this.currencySymbol });
    },
    thead() {
      const named = ["hetzner", "linode"].includes(this.cloudProvider?.provider);
      return [...(named ? ["Name"] : []), "Core(s)", "Memory", "Storage", "Bandwidth", "Price", this.amountTitle, "Active"];
    },
    cloudProviderId() {
      return this.$route.params.id;
    },
    sizeList() {
      const selectedSize = this.sizes.find(
        (size) => size.name === this.currentTab
      );
      return selectedSize ? selectedSize.list : [];
    },
    isAllSizesVisibleChecked: {
      get() {
        return this.sizes.length > 0 && 
          this.sizes.every(size => 
            size.list.every(row => row.is_visible)
          );
      },
      set(value) {
        this.sizes.forEach(size => {
          size.list.forEach(row => {
            row.is_visible = value;
          });
        });
      }
    },
    isAllVisibleChecked: {
    get() {
      const current = this.sizes.find(s => s.name === this.currentTab);
      return current?.list?.length > 0 && current.list.every(row => row.is_visible);
    },
    set(value) {
      const current = this.sizes.find(s => s.name === this.currentTab);
      if (current?.list) {
        current.list.forEach(row => {
          row.is_visible = value;
        });
      }
    }
  }
  },
  created() {
    this.fetchCloudProvider();
    Promise.all([this.fetchPlans(), this.fetchRegions()])
      .then(() => this.savedPlans)
      .then(this.openFirstRegion)
      .catch(() => {});
    this.currencySymbol = window?.siteSettings?.currency_symbol || '$';
  },
  methods: {
    isInPlan(regionValue) {
      return this.serverPlans.some(
        (plan) =>
          plan.region === regionValue &&
          plan.plans.some((subPlan) => subPlan.visible === 1)
      );
    },
    fetchCloudProvider() {
      this.$axios
        .get(`/admin/cloud-providers/${this.cloudProviderId}`)
        .then(({ data }) => {
          this.cloudProvider = { id: this.cloudProviderId, ...data };
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
    },
    openFirstRegion() {
      const open = this.regions.filter((region) => region.available);
      const first = open.find((region) => this.isInPlan(region.value)) ?? open[0];
      if (this.plans.region || !first) return;
      this.plans.region = first.value;
      this.fetchSizes();
    },
    fetchPlans() {
      this.savedPlans = this.$axios
        .get(`/admin/cloud-providers/${this.cloudProviderId}/plans`)
        .then(({ data }) => {
          this.serverPlans = data.plans;
        });
      return this.savedPlans.catch(({ response }) => {
        this.$toast.error(response.data.message);
      });
    },
    fetchRegions() {
      return this.$axios
        .get(`/admin/cloud-providers/${this.cloudProviderId}/regions`)
        .then(({ data }) => {
          this.regions = data;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        }).finally(() => {
          this.loading = false;
        });
    },
    async fetchSizes() {
      if (this.plans.region == "") return;
      this.currentTab = "";
      this.sizes = [];
      this.refreshing = true
      // Only the newest request may fill the table: saving would store another location's sizes.
      const request = (this.sizesRequest = (this.sizesRequest ?? 0) + 1);
      const outdated = () => request !== this.sizesRequest;
      // Without the saved plans every size looks switched off, so wait for them too.
      Promise.all([
        this.$axios.get(
          `/admin/cloud-providers/${this.cloudProviderId}/sizes?region=${this.plans.region}`
        ),
        this.savedPlans,
      ])
        .then(([{ data }]) => {
          if (outdated()) return;
          this.currency = data.currency ?? 'USD'
          var region = this.serverPlans.find((row) => {
            return row.region == this.plans.region;
          });
          if (data.sizes.length) {
            var formattedData = data.sizes.map((size) => {
              var sizes = size.list.map((row) => {
                if (region && region.plans) {
                  var plan = region.plans.find((selectedPlan) => {
                    return selectedPlan.size_slug == row.slug;
                  });

                  if (plan) {
                    row.amount = plan.price_per_month;

                    if (plan.visible) {
                      row.is_visible = true;
                    } else {
                      row.is_visible = false;
                    }

                    if (plan.is_recommended) {
                      row.is_recommended = true;
                    } else {
                      row.is_recommended = false;
                    }

                    if (plan.is_popular) {
                      row.is_popular = true;
                    } else {
                      row.is_popular = false;
                    }
                  } else {
                    row.amount = row.price;
                    row.is_visible = false;
                    row.is_popular = false;
                    row.is_recommended = false;
                  }
                } else {
                  row.amount = row.price;
                  row.is_visible = false;
                  row.is_popular = false;
                  row.is_recommended = false;
                }
                return row;
              });

              return {
                name: size.name,
                list: sizes,
              };
            });

            this.sizes = formattedData;
            this.currentTab = formattedData[0].name;
          }
        })
        .catch(({ response }) => {
          if (!outdated()) this.$toast.error(response.data.message);
        })
        .finally(() => {
          if (!outdated()) this.refreshing = false
        });
    },
    save() {
      this.processing = true;
      const sizesArr = this.sizes.flatMap((size) => size.list);
      const region = this.regions.find(
        (row) => row.value === this.plans.region
      );
      const payload = {
        provider: this.cloudProvider.provider,
        region: this.plans.region,
        region_code: region?.country_code || "",
        plans: sizesArr,
      };

      this.$axios
        .post(`/admin/cloud-providers/${this.cloudProviderId}/plans`, payload)
        .then(({ data }) => {
          this.$toast.success(data.message);
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.processing = false;
          this.fetchPlans();
        }); 
    },
  },
};
</script>
