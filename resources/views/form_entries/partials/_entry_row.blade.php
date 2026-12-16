<tr class="hover:bg-indigo-50 group fast-row">
    <td
        class="px-1 py-1 whitespace-nowrap text-center align-middle w-12 border-r border-r-gray-300 bg-gray-50 sticky left-0 z-10 group-hover:bg-indigo-50">
        <div class="inline-flex items-center justify-center gap-0.5">
            <button type="button" @click="moveRowUp(row)"
                :disabled="getRowIndex(row) === 0"
                class="text-gray-400 hover:text-indigo-600 disabled:opacity-10 opacity-0 group-hover:opacity-100 p-0.5 text-[10px] leading-none"
                title="{{ __('Yukarı Taşı') }}">▲</button>

            <input type="number" min="1" :max="rows.length" :value="getRowNumber(row)"
                @change="moveRowTo(row, $event.target.value)"
                class="w-9 h-7 text-center text-xs font-black text-indigo-950 bg-white rounded border border-gray-300 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 p-0 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none cursor-pointer hover:bg-gray-50"
                title="{{ __('Sıra numarası (Rakamı değiştirin)') }}">

            <button type="button" @click="moveRowDown(row)"
                :disabled="getRowIndex(row) === rows.length - 1"
                class="text-gray-400 hover:text-indigo-600 disabled:opacity-10 opacity-0 group-hover:opacity-100 p-0.5 text-[10px] leading-none"
                title="{{ __('Aşağı Taşı') }}">▼</button>
        </div>
    </td>

    @if(!empty($showStatusTag))
        <td class="px-2 py-1 whitespace-nowrap align-middle border-r border-gray-200 bg-slate-50/70">
            <div class="flex flex-col gap-0.5">
                <span class="inline-flex items-center px-1.5 py-0.5 rounded border text-[10px] font-bold w-fit"
                    :class="getSourceStatusClass(row.source_status)"
                    x-text="getSourceStatusLabel(row.source_status)"></span>
                <span class="text-[10px] text-slate-500 truncate max-w-[130px]"
                    x-text="row.source_user_name || ''"
                    :title="row.source_user_name || ''"></span>
            </div>
        </td>
    @endif

    @foreach ($fieldsToRender as $colIndex => $fieldItem)
        @php
            $field = is_array($fieldItem) ? (object) $fieldItem : $fieldItem;
            $fId = $field->id;
            $fType = $field->type;
            $fRequired = !empty($field->is_required);
            $fCalculated = !empty($field->is_calculated);
        @endphp
        <td :style="getColumnStickyStyle('{{ $fId }}')"
            :class="getColumnStickyClass('{{ $fId }}', 'td')"
            tabindex="0"
            @paste="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
            class="px-2 sm:px-4 py-2 whitespace-nowrap min-w-[160px] align-middle relative group/cell focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-400"
            @if ($fType === 'master_data')
                @mouseenter="const t = getMasterDataParentMismatch(row, fields[{{ $colIndex }}])?.message || getClearedMismatch(row, '{{ $fId }}') || getCellDisabledReason(fields[{{ $colIndex }}], row); if ($el.title !== t) $el.title = t;"
            @else
                @mouseenter="const t = getCellDisabledReason(fields[{{ $colIndex }}], row); if ($el.title !== t) $el.title = t;"
            @endif>

            @if (isset($partitionField) && $fId == $partitionField->id && !empty($partitionValue))
                <div tabindex="0"
                     @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                     class="relative w-full flex items-center justify-between gap-1.5 bg-amber-50/90 border border-amber-300 text-amber-900 rounded-md px-3 py-1.5 text-xs font-bold select-none cursor-cell focus:outline-none focus:ring-2 focus:ring-indigo-500"
                     title="{{ __('Bu form için') }} {{ $partitionField->label }} {{ __('değeri') }} '{{ $partitionValue }}' {{ __('olarak kilitlenmiştir. Sıralı yapıştırmak için buradan Ctrl+V yapabilirsiniz.') }}">
                    <div class="flex items-center gap-1.5 truncate">
                        <svg class="w-3.5 h-3.5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        <span class="truncate font-mono">{{ $partitionValue }}</span>
                    </div>
                    <span class="text-[9px] text-amber-700 bg-amber-200/80 px-1.5 py-0.5 rounded font-black tracking-wider uppercase shrink-0">{{ __('KİLİTLİ') }}</span>
                </div>
            @elseif ($fType === 'text')
                <input type="text"
                    :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                    :data-field-id="'{{ $fId }}'"
                    :data-row-index="getRowIndex(row)"
                    :readonly="isFieldDisabled(fields[{{ $colIndex }}], row)"
                    :required="isFieldRequired(fields[{{ $colIndex }}], row)"
                    :value="isFieldDisabled(fields[{{ $colIndex }}], row) ? '-' : (row.values['{{ $fId }}'] ?? '')"
                    @input="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) { row.values['{{ $fId }}'] = $event.target.value; recalculateRow(row); scheduleTotalsUpdate(); }"
                    @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                    @dblclick="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) promptFillDown(row, '{{ $fId }}')"
                    :class="isFieldDisabled(fields[{{ $colIndex }}], row)
                        ? 'bg-slate-100 text-slate-400 border-dashed cursor-cell select-none opacity-80'
                        : (isFieldRequired(fields[{{ $colIndex }}], row) && !{{ $fRequired ? 'true' : 'false' }}
                            ? 'border-l-4 border-l-red-500 border-gray-300'
                            : 'border-gray-300')"
                    class="w-full rounded-md focus:border-indigo-500 focus:ring-indigo-500 text-sm">
            @elseif ($fType === 'number')
                <div class="relative w-full">
                    <input type="text"
                        inputmode="decimal"
                        :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                        :data-field-id="'{{ $fId }}'"
                        :data-row-index="getRowIndex(row)"
                        :readonly="isFieldDisabled(fields[{{ $colIndex }}], row) || isFieldCalculated(fields[{{ $colIndex }}], row)"
                        :required="isFieldRequired(fields[{{ $colIndex }}], row) && !isFieldCalculated(fields[{{ $colIndex }}], row)"
                        :value="isFieldDisabled(fields[{{ $colIndex }}], row) ? '-' : formatInputDisplay(row.values['{{ $fId }}'])"
                        @input="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) handleNumberInput($event, row, '{{ $fId }}')"
                        @blur="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) handleNumberBlur($event, row, '{{ $fId }}')"
                        @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                        @dblclick="if (!isFieldCalculated(fields[{{ $colIndex }}], row) && !isFieldDisabled(fields[{{ $colIndex }}], row)) promptFillDown(row, '{{ $fId }}')"
                        :class="getNumberCellClass(row, fields[{{ $colIndex }}], {{ $fRequired ? 'true' : 'false' }})"
                        class="w-full rounded-md focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium text-right pr-2">
                </div>
            @elseif ($fType === 'textarea')
                <textarea
                    :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                    :data-field-id="'{{ $fId }}'"
                    :data-row-index="getRowIndex(row)"
                    :readonly="isFieldDisabled(fields[{{ $colIndex }}], row)"
                    :required="isFieldRequired(fields[{{ $colIndex }}], row)"
                    :value="isFieldDisabled(fields[{{ $colIndex }}], row) ? '-' : (row.values['{{ $fId }}'] ?? '')"
                    @input="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) { row.values['{{ $fId }}'] = $event.target.value; recalculateRow(row); scheduleTotalsUpdate(); }"
                    @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                    @dblclick="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) promptFillDown(row, '{{ $fId }}')"
                    rows="1"
                    :class="isFieldDisabled(fields[{{ $colIndex }}], row)
                        ? 'bg-slate-100 text-slate-400 border-dashed cursor-cell select-none opacity-80'
                        : (isFieldRequired(fields[{{ $colIndex }}], row) && !{{ $fRequired ? 'true' : 'false' }}
                            ? 'border-l-4 border-l-red-500 border-gray-300'
                            : 'border-gray-300')"
                    class="w-full rounded-md focus:border-indigo-500 focus:ring-indigo-500 text-sm resize-y"></textarea>
            @elseif ($fType === 'date')
                <input type="date"
                    :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                    :data-field-id="'{{ $fId }}'"
                    :data-row-index="getRowIndex(row)"
                    :disabled="isFieldDisabled(fields[{{ $colIndex }}], row)"
                    :required="isFieldRequired(fields[{{ $colIndex }}], row)"
                    :value="row.values['{{ $fId }}'] ?? ''"
                    @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                    @dblclick="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) promptFillDown(row, '{{ $fId }}')"
                    @change="row.values['{{ $fId }}'] = $event.target.value; clearClearedMismatch(row, '{{ $fId }}'); clearNewlyDisabledFields(row); recalculateRow(row); scheduleTotalsUpdate()"
                    :class="isFieldDisabled(fields[{{ $colIndex }}], row)
                        ? 'bg-slate-100 text-slate-400 border-dashed pointer-events-none select-none opacity-80'
                        : (getFieldValidationIssue(row, fields[{{ $colIndex }}])
                            ? 'bg-rose-50 border-rose-500 text-rose-700 font-bold ring-1 ring-rose-400'
                            : (isFieldRequired(fields[{{ $colIndex }}], row) && !{{ $fRequired ? 'true' : 'false' }}
                                ? 'border-l-4 border-l-red-500 border-gray-300'
                                : 'border-gray-300'))"
                    class="w-full rounded-md focus:border-indigo-500 focus:ring-indigo-500 text-sm">
            @elseif ($fType === 'year')
                @php
                    $currentYear = (int) date('Y');
                    $yearOpts = $field->options ?? [];
                    if (is_string($yearOpts)) {
                         $yearOpts = json_decode($yearOpts, true) ?? [];
                    }
                    $rawYears = [];
                    if (($yearOpts['year_mode'] ?? '') === 'custom' && !empty($yearOpts['year_custom_list'])) {
                        $rawYears = array_filter(array_map('intval', explode(',', $yearOpts['year_custom_list'])));
                    } else {
                        $past = isset($yearOpts['year_past']) ? (int)$yearOpts['year_past'] : 1;
                        $future = isset($yearOpts['year_future']) ? (int)$yearOpts['year_future'] : 2;
                        for ($y = $currentYear - $past; $y <= $currentYear + $future; $y++) {
                            $rawYears[] = $y;
                        }
                    }
                    $rawYears = array_values(array_unique($rawYears));
                    sort($rawYears);
                @endphp
                <div class="relative w-full">
                    <select
                        :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                        :data-field-id="'{{ $fId }}'"
                        :data-row-index="getRowIndex(row)"
                        :disabled="isFieldDisabled(fields[{{ $colIndex }}], row)"
                        :required="isFieldRequired(fields[{{ $colIndex }}], row)"
                        :value="row.values['{{ $fId }}'] ?? ''"
                        @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                        @keydown.delete.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        @keydown.backspace.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        @change="row.values['{{ $fId }}'] = $event.target.value; clearClearedMismatch(row, '{{ $fId }}'); clearNewlyDisabledFields(row); recalculateRow(row); scheduleTotalsUpdate()"
                        class="w-full rounded-md focus:border-indigo-500 focus:ring-indigo-500 text-sm pr-7"
                        :class="getSelectCellClass(row, fields[{{ $colIndex }}], {{ $fRequired ? 'true' : 'false' }}, true)">
                        <option value="" x-text="isFieldDisabled(fields[{{ $colIndex }}], row) ? '-' : (row.values['{{ $fId }}'] && getFieldValidationIssue(row, fields[{{ $colIndex }}]) ? (row.values['{{ $fId }}'] + ' (' + i18n.invalidYear + ')') : '{{ __('Yıl Seçiniz...') }}')"></option>
                        @foreach ($rawYears as $y)
                            @php
                                $lbl = (string)$y;
                                if ($y === $currentYear + 1) $lbl .= ' (' . __('Hedef Yılı') . ')';
                                elseif ($y === $currentYear) $lbl .= ' (' . __('Bu Yıl') . ')';
                            @endphp
                            <option value="{{ $y }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                    <button type="button"
                        x-show="row.values['{{ $fId }}'] && !isFieldDisabled(fields[{{ $colIndex }}], row)"
                        @click.stop.prevent="clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        tabindex="-1"
                        title="{{ __('Seçimi Temizle (Delete veya Backspace ile de silebilirsiniz)') }}"
                        class="absolute right-6 top-1/2 -translate-y-1/2 w-4 h-4 rounded-full bg-gray-200/90 hover:bg-rose-500 hover:text-white text-gray-500 flex items-center justify-center text-[10px] font-black cursor-pointer">
                        &times;
                    </button>
                </div>
            @elseif ($fType === 'select')
                <div class="relative w-full">
                    <button type="button"
                        :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                        :data-field-id="'{{ $fId }}'"
                        :data-row-index="getRowIndex(row)"
                        :aria-disabled="isFieldDisabled(fields[{{ $colIndex }}], row)"
                        @click="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.enter.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.space.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.arrow-down.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                        @keydown.delete.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        @keydown.backspace.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        class="w-full text-left rounded-md text-sm pr-7 pl-3 py-1.5 flex items-center justify-between border select-none focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        :class="getSelectCellClass(row, fields[{{ $colIndex }}], {{ $fRequired ? 'true' : 'false' }}, false)">
                        <span class="truncate block flex-1" x-text="row.values['{{ $fId }}'] || (isFieldDisabled(fields[{{ $colIndex }}], row) ? '-' : '{{ __('Seçiniz...') }}')"></span>
                        <span class="text-gray-400 shrink-0 ml-1 text-[10px] leading-none" aria-hidden="true">▾</span>
                    </button>
                    <button type="button"
                        x-show="row.values['{{ $fId }}'] && !isFieldDisabled(fields[{{ $colIndex }}], row)"
                        @click.stop.prevent="clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        tabindex="-1"
                        title="{{ __('Seçimi Temizle (Delete veya Backspace ile de silebilirsiniz)') }}"
                        class="absolute right-6 top-1/2 -translate-y-1/2 w-4 h-4 rounded-full bg-gray-200/90 hover:bg-rose-500 hover:text-white text-gray-500 flex items-center justify-center text-[10px] font-black cursor-pointer">
                        &times;
                    </button>
                </div>
            @elseif ($fType === 'master_data')
                <div class="relative w-full">
                    <button type="button"
                        :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                        :data-field-id="'{{ $fId }}'"
                        :data-row-index="getRowIndex(row)"
                        :aria-disabled="isFieldDisabled(fields[{{ $colIndex }}], row) || isMasterDataDisabled(row, fields[{{ $colIndex }}])"
                        @click="if (!isFieldDisabled(fields[{{ $colIndex }}], row) && !isMasterDataDisabled(row, fields[{{ $colIndex }}])) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.enter.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row) && !isMasterDataDisabled(row, fields[{{ $colIndex }}])) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.space.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row) && !isMasterDataDisabled(row, fields[{{ $colIndex }}])) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.arrow-down.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row) && !isMasterDataDisabled(row, fields[{{ $colIndex }}])) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                        @keydown.delete.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        @keydown.backspace.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        class="w-full text-left rounded-md text-sm pr-7 pl-3 py-1.5 flex items-center justify-between border select-none focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        :class="getMasterDataCellClass(row, fields[{{ $colIndex }}], {{ $fRequired ? 'true' : 'false' }})">
                        <span class="truncate block flex-1" x-text="row.values['{{ $fId }}'] || (isFieldDisabled(fields[{{ $colIndex }}], row) ? '-' : getMasterDataPlaceholder(row, fields[{{ $colIndex }}]))"></span>
                        <span class="text-gray-400 shrink-0 ml-1 text-[10px] leading-none" aria-hidden="true">▾</span>
                    </button>
                    <button type="button"
                        x-show="row.values['{{ $fId }}'] && (!isMasterDataDisabled(row, fields[{{ $colIndex }}]) || getMasterDataParentMismatch(row, fields[{{ $colIndex }}])) && !isFieldDisabled(fields[{{ $colIndex }}], row)"
                        @click.stop.prevent="clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        tabindex="-1"
                        title="{{ __('Seçimi Temizle (Delete veya Backspace ile de silebilirsiniz)') }}"
                        class="absolute right-6 top-1/2 -translate-y-1/2 w-4 h-4 rounded-full bg-gray-200/90 hover:bg-rose-500 hover:text-white text-gray-500 flex items-center justify-center text-[10px] font-black cursor-pointer">
                        &times;
                    </button>
                </div>
            @elseif ($fType === 'auto_user')
                <div>
                    <input type="text" value="{{ Auth::user()->name }}" readonly
                        :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                        :data-field-id="'{{ $fId }}'"
                        :data-row-index="getRowIndex(row)"
                        @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                        class="w-full rounded-md border-gray-200 bg-gray-100 text-gray-500 text-sm cursor-cell focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            @elseif ($fType === 'user_list')
                <div class="relative w-full">
                    <button type="button"
                        :id="'cell_' + getRowIndex(row) + '_{{ $fId }}'"
                        :data-field-id="'{{ $fId }}'"
                        :data-row-index="getRowIndex(row)"
                        :aria-disabled="isFieldDisabled(fields[{{ $colIndex }}], row)"
                        @click="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.enter.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.space.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @keydown.arrow-down.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) openSearchableDropdown($event, row, fields[{{ $colIndex }}], getRowIndex(row))"
                        @paste.stop="handlePaste($event, getRowIndex(row), {{ $colIndex }})"
                        @keydown.delete.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        @keydown.backspace.prevent="if (!isFieldDisabled(fields[{{ $colIndex }}], row)) clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        class="w-full text-left rounded-md text-sm pr-7 pl-3 py-1.5 flex items-center justify-between border select-none focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        :class="getSelectCellClass(row, fields[{{ $colIndex }}], {{ $fRequired ? 'true' : 'false' }}, false)">
                        <span class="truncate block flex-1" x-text="row.values['{{ $fId }}'] || (isFieldDisabled(fields[{{ $colIndex }}], row) ? '-' : '{{ __('Kullanıcı Seçiniz...') }}')"></span>
                        <span class="text-gray-400 shrink-0 ml-1 text-[10px] leading-none" aria-hidden="true">▾</span>
                    </button>
                    <button type="button"
                        x-show="row.values['{{ $fId }}'] && !isFieldDisabled(fields[{{ $colIndex }}], row)"
                        @click.stop.prevent="clearSelect(row, '{{ $fId }}', fields[{{ $colIndex }}])"
                        tabindex="-1"
                        title="{{ __('Seçimi Temizle (Delete veya Backspace ile de silebilirsiniz)') }}"
                        class="absolute right-6 top-1/2 -translate-y-1/2 w-4 h-4 rounded-full bg-gray-200/90 hover:bg-rose-500 hover:text-white text-gray-500 flex items-center justify-center text-[10px] font-black cursor-pointer">
                        &times;
                    </button>
                </div>
            @endif

            <!-- Excel Doldurma Noktası (Fill Handle) -->
            @if ($fType !== 'auto_user' && !$fCalculated)
                <div x-show="!isFieldDisabled(fields[{{ $colIndex }}], row)"
                     @dblclick.stop="promptFillDown(row, '{{ $fId }}')"
                     class="fill-handle-dot opacity-0 group-hover/cell:opacity-100"
                     title="{{ __('Aşağı doğru doldurmak için çift tıklayın (Onaylı)') }}"></div>
            @endif

        </td>
    @endforeach

    <td class="w-12 px-2 py-1 whitespace-nowrap text-center sticky right-0 z-10 bg-white group-hover:bg-indigo-50 border-l border-l-gray-300">
        <button type="button" @click.stop="promptDeleteRow(row)"
            class="text-red-500 hover:text-red-700 bg-red-50 hover:bg-red-100 p-1.5 rounded-lg cursor-pointer"
            title="{{ __('Satırı Sil (Doluysa Onay İster)') }}" x-show="rows.length > 1">
            <svg class="w-3.5 h-3.5 pointer-events-none" fill="none" stroke="currentColor"
                viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                    stroke-width="2"
                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                </path>
            </svg>
        </button>
    </td>
</tr>
