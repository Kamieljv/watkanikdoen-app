<template>
  <div class="flex flex-col space-y-3">
    <!-- Frequency -->
    <div>
      <label :for="ids.frequency" class="text-sm">{{ t("label") }}</label>
      <select
        :id="ids.frequency"
        v-model="state.frequency"
        class="block w-full mt-1 rounded-md border-gray-300 text-sm"
      >
        <option :value="null">{{ t("once") }}</option>
        <option value="daily">{{ t("daily") }}</option>
        <option value="weekly">{{ t("weekly") }}</option>
        <option value="monthly">{{ t("monthly") }}</option>
      </select>
    </div>

    <template v-if="state.frequency">
      <!-- Every X days/weeks/months -->
      <div>
        <label :for="ids.interval" class="text-sm">{{ intervalLabel }}</label>
        <input
          :id="ids.interval"
          v-model.number="state.interval"
          type="number"
          min="1"
          max="52"
          class="block w-24 mt-1 rounded-md border-gray-300 text-sm"
        />
      </div>

      <!-- Weekly: which days -->
      <div v-if="state.frequency === 'weekly'">
        <span class="text-sm">{{ t("on_weekdays") }}</span>
        <div class="flex flex-wrap gap-x-4 gap-y-2 mt-1">
          <div
            v-for="code in WEEKDAYS"
            :key="code"
            class="flex items-center gap-1"
          >
            <Checkbox
              v-model="state.weekdays"
              :input-id="`${ids.weekday}-${code}`"
              :value="code"
            />
            <label :for="`${ids.weekday}-${code}`" class="text-sm">
              {{ weekdayLabel(code).slice(0, 2) }}
            </label>
          </div>
        </div>
        <p class="text-xs text-gray-500 mt-1">
          Niets aangevinkt: de weekdag van de begindatum.
        </p>
      </div>

      <!-- Monthly: a day of the month, or e.g. the first Saturday -->
      <div v-if="state.frequency === 'monthly'" class="flex flex-col space-y-2">
        <span class="text-sm">{{ t("monthly_by") }}</span>
        <div class="flex items-center gap-2">
          <RadioButton
            v-model="state.monthlyMode"
            :input-id="`${ids.mode}-day`"
            value="day"
          />
          <label :for="`${ids.mode}-day`" class="text-sm">
            {{ t("monthly_by_day") }}
          </label>
        </div>
        <div class="flex items-center gap-2">
          <RadioButton
            v-model="state.monthlyMode"
            :input-id="`${ids.mode}-weekday`"
            value="weekday"
          />
          <label :for="`${ids.mode}-weekday`" class="text-sm">
            {{ t("monthly_by_weekday") }}
          </label>
        </div>

        <div v-if="state.monthlyMode === 'day'">
          <label :for="ids.monthDay" class="text-sm">{{
            t("month_day")
          }}</label>
          <input
            :id="ids.monthDay"
            v-model.number="state.monthDay"
            type="number"
            min="1"
            max="31"
            :placeholder="startDay ? String(startDay) : ''"
            class="block w-24 mt-1 rounded-md border-gray-300 text-sm"
          />
          <p class="text-xs text-gray-500 mt-1">{{ t("month_day_help") }}</p>
        </div>

        <div v-else class="flex gap-2">
          <select
            v-model="state.weekOfMonth"
            :aria-label="t('week_of_month')"
            class="rounded-md border-gray-300 text-sm"
          >
            <option v-for="week in WEEKS_OF_MONTH" :key="week" :value="week">
              {{ t(`weeks_of_month.${week}`) }}
            </option>
          </select>
          <select
            v-model="state.monthWeekday"
            :aria-label="t('weekday')"
            class="rounded-md border-gray-300 text-sm"
          >
            <option v-for="code in WEEKDAYS" :key="code" :value="code">
              {{ weekdayLabel(code) }}
            </option>
          </select>
        </div>
      </div>

      <!-- Until -->
      <div>
        <label :for="ids.until" class="text-sm">{{ t("until_label") }}</label>
        <input
          :id="ids.until"
          v-model="state.until"
          type="date"
          :min="startDate || undefined"
          class="block mt-1 rounded-md border-gray-300 text-sm"
        />
        <p class="text-xs text-gray-500 mt-1">{{ t("until_help") }}</p>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
/**
 * Recurrence fields for a report (see App\Models\Concerns\HasRecurrence).
 * Writes the recurrence_* columns onto the given report object; fields that do not apply
 * to the chosen frequency are sent as null.
 */
import { computed, reactive, watch } from "vue";
import { v4 as uuid } from "uuid";
import { useTranslate } from "@composables";

const __ = useTranslate();
const t = (key: string) => __(`acties.recurrence.${key}`);

const WEEKDAYS = ["MO", "TU", "WE", "TH", "FR", "SA", "SU"];
const WEEKS_OF_MONTH = [1, 2, 3, 4, -1];

const props = defineProps({
  // The report; recurrence_* fields are set on it
  modelValue: {
    type: Object,
    required: true,
  },
});

const report = props.modelValue;
const id = uuid();
const ids = {
  frequency: `${id}-frequency`,
  interval: `${id}-interval`,
  weekday: `${id}-weekday`,
  mode: `${id}-mode`,
  monthDay: `${id}-month-day`,
  until: `${id}-until`,
};

const startDate = computed(() => report.start_date as string | undefined);
// Weekday (MO-SU) and day of the month of the start date, as defaults
const startWeekday = computed(() => {
  if (!startDate.value) return "MO";
  const day = new Date(startDate.value).getDay(); // 0 = Sunday
  return WEEKDAYS[(day + 6) % 7];
});
const startDay = computed(() =>
  startDate.value ? new Date(startDate.value).getDate() : null,
);

const state = reactive({
  frequency: (report.recurrence_frequency ?? null) as string | null,
  interval: report.recurrence_interval ?? 1,
  weekdays: (report.recurrence_frequency === "weekly"
    ? (report.recurrence_weekdays ?? [])
    : []) as string[],
  monthlyMode: report.recurrence_week_of_month != null ? "weekday" : "day",
  monthDay: report.recurrence_month_day ?? null,
  weekOfMonth: report.recurrence_week_of_month ?? 1,
  monthWeekday:
    report.recurrence_week_of_month != null
      ? (report.recurrence_weekdays?.[0] ?? startWeekday.value)
      : startWeekday.value,
  until: report.recurrence_until ?? null,
});

const intervalLabel = computed(
  () =>
    ({
      daily: "Elke hoeveel dagen?",
      weekly: "Elke hoeveel weken?",
      monthly: "Elke hoeveel maanden?",
    })[state.frequency as string] ?? t("interval"),
);

const weekdayLabel = (code: string) => {
  const label = t(`weekdays.${code}`);
  return label.charAt(0).toUpperCase() + label.slice(1);
};

// Follow the start date for the monthly weekday until the visitor picks one
watch(startWeekday, (weekday, previous) => {
  if (state.monthWeekday === previous) state.monthWeekday = weekday;
});

// Write the columns onto the report
watch(
  state,
  () => {
    const frequency = state.frequency;
    const byWeekday =
      frequency === "monthly" && state.monthlyMode === "weekday";

    report.recurrence_frequency = frequency;
    report.recurrence_interval = frequency
      ? Math.max(1, Number(state.interval) || 1)
      : 1;
    report.recurrence_weekdays =
      frequency === "weekly" && state.weekdays.length
        ? WEEKDAYS.filter((code) => state.weekdays.includes(code))
        : byWeekday
          ? [state.monthWeekday]
          : null;
    report.recurrence_month_day =
      frequency === "monthly" && !byWeekday && state.monthDay
        ? Number(state.monthDay)
        : null;
    report.recurrence_week_of_month = byWeekday ? state.weekOfMonth : null;
    report.recurrence_until = frequency ? state.until || null : null;
  },
  { deep: true, immediate: true },
);
</script>
