<?php

namespace App\Http\Controllers;

use App\Models\FormEntryM;
use App\Models\FormTemplateM;
use App\Models\FormRevisionRequestM;
use App\Models\MasterDataItemM;
use App\Services\FormEntryS;
use App\Services\PermissionS;
use App\Services\ActivityLogS;
use App\Services\FormScheduleS;
use App\Services\FormExportS;
use App\Services\SettingS;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

class FormEntryC extends Controller
{
    protected FormEntryS $formEntryService;
    protected PermissionS $permissionService;
    protected ActivityLogS $activityLogService;
    protected FormScheduleS $formScheduleService;
    protected FormExportS $formExportService;

    public function __construct(
        FormEntryS $formEntryService,
        PermissionS $permissionService,
        ActivityLogS $activityLogService,
        FormScheduleS $formScheduleService,
        FormExportS $formExportService
    ) {
        $this->formEntryService = $formEntryService;
        $this->permissionService = $permissionService;
        $this->activityLogService = $activityLogService;
        $this->formScheduleService = $formScheduleService;
        $this->formExportService = $formExportService;
    }

    public function index(Request $request)
    {
        $user = $request->user() ?? Auth::user();
        $isSuperAdmin = $user ? (($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1) : false;
        $baseQuery = $this->formEntryService->getVisibleEntriesQuery($user);

        $scope = $request->get('scope', 'all');

        // Alt parçalar (bir konsolide forma bağlanmış olanlar) ana listede müstakil satır olarak değil,
        // ana konsolide formun altında hiyerarşik alt bileşen olarak gösterilir.
        $rootQuery = (clone $baseQuery)->whereNull('parent_id');

        // Status sayaçları:
        // Eğer kapsam 'partitions' ise tüm parçalı kayıtlar baz alınır,
        // Diğer durumlarda (tümü veya konsolide) ana/bağımsız formlar baz alınarak mükerrer alt taslak kirliliği önlenir.
        $countQuery = $scope === 'partitions' ? (clone $baseQuery)->whereNotNull('partition_value') : (clone $rootQuery);

        $hasPendingRevisionScope = function ($q) use ($scope) {
            $q->whereHas('revisionRequests', fn($rq) => $rq->where('status', 'pending'));
            if ($scope !== 'partitions') {
                $q->orWhereHas('children.revisionRequests', fn($rq) => $rq->where('status', 'pending'));
            }
        };

        $statusCounts = [
            'all' => (clone $countQuery)->count(),
            'submitted' => (clone $countQuery)->where('status', 'submitted')->count(),
            'approved' => (clone $countQuery)->where('status', 'approved')
                ->whereDoesntHave('revisionRequests', fn($q) => $q->where('status', 'pending'))
                ->count(),
            'draft' => (clone $countQuery)->where('status', 'draft')->count(),
            'rejected' => (clone $countQuery)->where('status', 'rejected')->count(),
            'revision_pending' => (clone $countQuery)->where($hasPendingRevisionScope)->count(),
        ];

        $scopeCounts = [
            'all' => (clone $rootQuery)->count(),
            'consolidated' => (clone $baseQuery)->where('is_consolidated', true)->count(),
            'partitions' => (clone $baseQuery)->whereNotNull('partition_value')->count(),
        ];

        $query = clone $baseQuery;

        if ($scope === 'consolidated') {
            $query->where('is_consolidated', true);
        } elseif ($scope === 'partitions') {
            $query->whereNotNull('partition_value');
        } else {
            // 'all' görünümünde sadece kök formları getir (alt parçalar ana formun altında açılır/kapanır gösterilir)
            $query->whereNull('parent_id');
        }

        if ($request->filled('status')) {
            if ($request->status === 'revision_pending') {
                $query->where($hasPendingRevisionScope);
            } elseif ($request->status === 'approved') {
                $query->where('status', 'approved')
                    ->whereDoesntHave('revisionRequests', fn($q) => $q->where('status', 'pending'));
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->get('filter_date') === 'today') {
            $query->whereDate('entry_date', today());
        }

        $canSeeMultipleUsers = $user
            ? ($isSuperAdmin
                || $this->permissionService->hasPermission($user, 'form_entries.view_all')
                || $this->permissionService->hasPermission($user, 'form_entries.view_group'))
            : false;

        $query->with([
            'template',
            'user.group',
            'user.managedGroups',
            'user.role',
            'revisionRequests',
            'approver',
            'children.template',
            'children.rows',
            'children.versions',
            'children.approver',
            'children.user.group',
            'children.user.managedGroups',
            'children.user.role',
            'children.revisionRequests',
            'parent',
            'partitionField',
            'versions'
        ]);

        if ($canSeeMultipleUsers) {
            $latestForUser = FormEntryM::from('form_entries as fe_u')
                ->selectRaw('MAX(COALESCE(fe_u.submitted_at, fe_u.updated_at))')
                ->whereColumn('fe_u.user_id', 'form_entries.user_id');

            if ($scope === 'consolidated') {
                $latestForUser->where('fe_u.is_consolidated', true);
            } elseif ($scope === 'partitions') {
                $latestForUser->whereNotNull('fe_u.partition_value');
            } else {
                $latestForUser->whereNull('fe_u.parent_id');
            }

            if ($request->filled('status') && in_array($request->status, ['draft', 'submitted', 'approved', 'rejected'])) {
                $latestForUser->where('fe_u.status', $request->status);
            }

            $query->orderByDesc($latestForUser)
                ->orderBy('form_entries.user_id', 'asc');
        }

        $entries = $query->orderBy('updated_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20)
            ->withQueryString();

        $canViewApprover = $user ? $this->permissionService->hasPermission($user, 'form_entries.view_approver') : false;
        $canConsolidate = $user ? ($isSuperAdmin || $this->permissionService->hasPermission($user, 'form_entries.consolidate')) : false;
        $canDelete = $user ? ($isSuperAdmin || $this->permissionService->hasPermission($user, 'form_entries.delete')) : false;

        // Konsolidasyon modalı için birleştirmeye uygun (parçalı ve henüz bir üst forma bağlanmamış) kayıtlar
        $eligibleForConsolidation = $canConsolidate
            ? (clone $baseQuery)
                ->whereNotNull('partition_value')
                ->whereNull('parent_id')
                ->where('is_consolidated', false)
                ->with(['template', 'rows', 'user'])
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->get()
            : collect();

        $existingConsolidatedMap = $canConsolidate
            ? (clone $baseQuery)
                ->where('is_consolidated', true)
                ->orderBy('id', 'asc')
                ->get(['id', 'user_id', 'form_template_id', 'title', 'status'])
                ->keyBy(fn($e) => "{$e->user_id}_{$e->form_template_id}")
                ->map(fn($e) => [
                    'id' => $e->id,
                    'user_id' => $e->user_id,
                    'template_id' => $e->form_template_id,
                    'title' => $e->title,
                    'status' => $e->status,
                    'url' => route('form-entries.show', $e),
                ])
            : collect();
        $currentUserConsolidated = ($user && $existingConsolidatedMap->isNotEmpty())
            ? $existingConsolidatedMap->first(fn($c) => $c['user_id'] === $user->id)
            : null;

        return view('form_entries.index', compact('entries', 'canViewApprover', 'statusCounts', 'scope', 'scopeCounts', 'eligibleForConsolidation', 'existingConsolidatedMap', 'currentUserConsolidated', 'canConsolidate', 'canDelete', 'canSeeMultipleUsers'));
    }

    public function selectTemplate(Request $request)
    {
        $accessibleIds = $this->formScheduleService->getAccessibleTemplateIds($request->user());
        $templates = FormTemplateM::with('schedules')->whereIn('id', $accessibleIds)->get();
        $canViewTargets = $this->permissionService->hasPermission($request->user(), 'form_templates.view_targets');

        return view('form_entries.select_template', compact('templates', 'canViewTargets'));
    }

    public function create(Request $request, FormTemplateM $formTemplate)
    {
        $user = $request->user();
        if (!$this->formScheduleService->canUserAccessTemplate($user, $formTemplate)) {
            abort(403, 'Bu form için erişim yetkiniz veya aktif bir takvim kuralınız bulunmuyor.');
        }

        // Mevcut şablonun alanlarını yükle
        $formTemplate->load(['fields', 'partitionField']);
        $date = now()->format('Y-m-d');

        $partitionField = null;
        $partitionValue = null;

        if ($formTemplate->isPartitioned() && $formTemplate->partitionField) {
            $partitionField = $formTemplate->partitionField;

            // Kullanıcının bu şablon için aktif olan Tek Parça ve Parçalı kayıtlarını tespit et
            $activeFullEntry = FormEntryM::where('form_template_id', $formTemplate->id)
                ->where('user_id', $user->id)
                ->whereNull('partition_value')
                ->where('is_consolidated', false)
                ->whereIn('status', ['draft', 'submitted', 'approved', 'rejected'])
                ->latest()
                ->first();

            $activePartialEntries = FormEntryM::where('form_template_id', $formTemplate->id)
                ->where('user_id', $user->id)
                ->where(function ($q) {
                    $q->whereNotNull('partition_value')
                      ->orWhere('is_consolidated', true);
                })
                ->whereIn('status', ['draft', 'submitted', 'approved', 'rejected'])
                ->get();

            $hasActiveFullEntry = (bool) $activeFullEntry;
            $hasActivePartialEntries = $activePartialEntries->isNotEmpty();

            // 1. Durum: Kullanıcı Tek Parça Giriş Başlatmak İstiyor (?full_entry=1)
            if ($request->boolean('full_entry')) {
                // Parçalı girişleri varsa tek parça başlatamaz!
                if ($hasActivePartialEntries) {
                    return redirect()->route('form-entries.create', $formTemplate)
                        ->with('warning', 'Bu şablon için parçalı veri girişleriniz bulunmaktadır. Çift veri girişi ve onay çakışmasını engellemek amacıyla tek parça giriş başlatamazsınız.');
                }

                // Zaten mevcut bir tek parça kaydı varsa yenisini açmak yerine mevcut kayda yönlendir
                if ($activeFullEntry) {
                    if ($activeFullEntry->status === 'draft' || $activeFullEntry->status === 'rejected') {
                        return redirect()->route('form-entries.edit', $activeFullEntry)
                            ->with('info', "Mevcut tek parça formunuza yönlendirildiniz (#{$activeFullEntry->id}).");
                    } elseif ($activeFullEntry->status === 'submitted') {
                        return redirect()->route('form-entries.show', $activeFullEntry)
                            ->with('warning', "Tüm işyerleri için daha önce onaya gönderilmiş tek parça kaydınız bulunmaktadır (#{$activeFullEntry->id}).");
                    } elseif ($activeFullEntry->status === 'approved') {
                        return redirect()->route('form-entries.show', $activeFullEntry)
                            ->with('warning', "Tüm işyerleri için onaylanmış tek parça kaydınız bulunmaktadır (#{$activeFullEntry->id}).");
                    }
                }

                $partitionValue = null;
            }
            // 2. Durum: Kullanıcı Belirli Bir Kriter / Parça İçin Giriş Yapmak İstiyor (?partition_value=...)
            elseif ($request->filled('partition_value')) {
                // Tek parça kaydı varsa parçalı giriş yapamaz!
                if ($hasActiveFullEntry) {
                    $statusLabel = match ($activeFullEntry->status) {
                        'draft' => 'taslak',
                        'submitted' => 'onay bekleyen',
                        'approved' => 'onaylanmış',
                        'rejected' => 'reddedilmiş',
                        default => $activeFullEntry->status
                    };
                    return redirect()->route('form-entries.create', $formTemplate)
                        ->with('warning', "Tüm işyerleri için {$statusLabel} tek parça hedef girişiniz bulunmaktadır (#{$activeFullEntry->id}). Çift giriş yapılmaması için parçalı giriş yapamazsınız.");
                }

                $partitionValue = trim($request->query('partition_value'));

                $existingEntryForPart = FormEntryM::where('form_template_id', $formTemplate->id)
                    ->where('user_id', $user->id)
                    ->where('partition_value', $partitionValue)
                    ->latest()
                    ->first();

                if ($existingEntryForPart) {
                    if ($existingEntryForPart->status === 'draft') {
                        return redirect()->route('form-entries.edit', $existingEntryForPart)
                            ->with('info', "'{$partitionValue}' bölümü için mevcut bir taslağınız bulundu (#{$existingEntryForPart->id}). Taslağınıza yönlendirildiniz.");
                    } elseif ($existingEntryForPart->status === 'submitted') {
                        return redirect()->route('form-entries.show', $existingEntryForPart)
                            ->with('warning', "'{$partitionValue}' bölümü için daha önce onaya gönderilmiş bir kaydınız bulunmaktadır (#{$existingEntryForPart->id}).");
                    } elseif ($existingEntryForPart->status === 'approved') {
                        return redirect()->route('form-entries.show', $existingEntryForPart)
                            ->with('warning', "'{$partitionValue}' bölümü için onaylanmış bir kaydınız bulunmaktadır (#{$existingEntryForPart->id}). Değişiklik yapmak istiyorsanız lütfen 'Düzenleme Talep Et (Revizyon)' butonunu kullanınız.");
                    } elseif ($existingEntryForPart->status === 'rejected') {
                        return redirect()->route('form-entries.edit', $existingEntryForPart)
                            ->with('warning', "'{$partitionValue}' bölümü için reddedilmiş bir kaydınız bulunmaktadır (#{$existingEntryForPart->id}). Taslağınıza yönlendirildiniz.");
                    }
                }
            }
            // 3. Durum: Henüz seçim yapılmadı -> Bölüm ve Yöntem Seçim Ekranı (select_partition)
            else {
                $partitionOptions = [];
                if ($partitionField->master_data_type_id) {
                    $mType = \App\Models\MasterDataTypeM::with('items')->find($partitionField->master_data_type_id);
                    if ($mType) {
                        foreach ($mType->items as $item) {
                            $partitionOptions[] = ['id' => $item->id, 'name' => $item->name];
                        }
                    }
                } elseif ($partitionField->options) {
                    $opts = is_array($partitionField->options) ? $partitionField->options : json_decode($partitionField->options, true);
                    if (is_array($opts)) {
                        foreach ($opts as $k => $v) {
                            $val = is_numeric($k) ? $v : $k;
                            $partitionOptions[] = ['id' => $val, 'name' => (string) $v];
                        }
                    }
                }

                $userEntries = FormEntryM::where('form_template_id', $formTemplate->id)
                    ->where('user_id', $user->id)
                    ->whereNotNull('partition_value')
                    ->orderBy('id', 'desc')
                    ->get()
                    ->keyBy('partition_value');

                $latestFullDraft = $activeFullEntry && $activeFullEntry->status === 'draft' ? $activeFullEntry : null;

                return view('form_entries.select_partition', compact(
                    'formTemplate',
                    'partitionField',
                    'partitionOptions',
                    'userEntries',
                    'latestFullDraft',
                    'activeFullEntry',
                    'hasActiveFullEntry',
                    'activePartialEntries',
                    'hasActivePartialEntries'
                ));
            }
        }

        // Artık taslak aramıyoruz, "Yeni Veri Girişi" her seferinde yepyeni bir kayıt açar.
        $existingEntry = null;

        $masterDataTree = \App\Models\MasterDataTypeM::with('items')->get()->keyBy('id')->toArray();
        $currentUserScope = $this->getUserScope($user);
        $usersList = \App\Models\UserM::where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name', 'group_id'])->toArray();
        $rawPinned = $user->preferences['pinned_columns'][(string) $formTemplate->id] ?? [];
        if (is_array($rawPinned) && !isset($rawPinned['left']) && !isset($rawPinned['right'])) {
            $pinnedColumns = [
                'left' => array_map('intval', $rawPinned),
                'right' => [],
            ];
        } else {
            $pinnedColumns = [
                'left' => array_map('intval', $rawPinned['left'] ?? []),
                'right' => array_map('intval', $rawPinned['right'] ?? []),
            ];
        }

        return view('form_entries.create', compact('formTemplate', 'date', 'existingEntry', 'masterDataTree', 'currentUserScope', 'usersList', 'pinnedColumns', 'partitionField', 'partitionValue'));
    }

    public function store(Request $request, FormTemplateM $formTemplate)
    {
        if ($request->has('rows_json') && is_string($request->rows_json)) {
            $decoded = json_decode($request->rows_json, true);
            if (is_array($decoded)) {
                $request->merge(['rows' => $decoded]);
            }
        }

        $request->validate([
            'entry_date' => 'required|date',
            'rows' => 'required|array',
            'action' => 'required|in:draft,submit'
        ]);

        // Artık benzersizlik kısıtlaması yok; ancak bu oturumda auto-save / taslak oluşturulmuşsa o taslağı güncelle
        $existingEntry = null;
        if ($request->filled('entry_id')) {
            $candidate = FormEntryM::where('id', $request->entry_id)
                ->where('user_id', $request->user()->id)
                ->where('status', 'draft')
                ->first();
            if ($candidate) {
                $existingEntry = $candidate;
            }
        }

        $status = $request->action === 'submit' ? 'submitted' : 'draft';
        $partitionValue = $request->filled('partition_value') ? trim($request->input('partition_value')) : null;

        // Onaya gönderme durumunda zorunlu alan ve bağlı (cascading) master_data doğrulaması (Backend koruması)
        if ($status === 'submitted') {
            $validationErrors = $this->formEntryService->validateRowsForSubmission(
                $formTemplate,
                $request->rows,
                $partitionValue,
                $formTemplate->partition_field_id
            );

            if (!empty($validationErrors)) {
                return back()->withInput()->withErrors([
                    'rows' => $this->formEntryService->formatValidationErrorsForFlash($validationErrors)
                ]);
            }
        }

        // Bölümlenmiş (Partitioned) şablonlarda Tek Parça vs Parçalı karşılıklı kilit kontrolü
        $formTemplate->loadMissing('partitionField');
        if ($formTemplate->isPartitioned() && $formTemplate->partitionField) {
            $activeFullEntry = FormEntryM::where('form_template_id', $formTemplate->id)
                ->where('user_id', $request->user()->id)
                ->whereNull('partition_value')
                ->where('is_consolidated', false)
                ->whereIn('status', ['draft', 'submitted', 'approved', 'rejected'])
                ->when($request->filled('entry_id'), function ($q) use ($request) {
                    $q->where('id', '!=', $request->entry_id);
                })
                ->latest()
                ->first();

            $activePartialEntries = FormEntryM::where('form_template_id', $formTemplate->id)
                ->where('user_id', $request->user()->id)
                ->where(function ($q) {
                    $q->whereNotNull('partition_value')
                      ->orWhere('is_consolidated', true);
                })
                ->whereIn('status', ['draft', 'submitted', 'approved', 'rejected'])
                ->when($request->filled('entry_id'), function ($q) use ($request) {
                    $q->where('id', '!=', $request->entry_id);
                })
                ->get();

            // Parçalı kayıt kaydedilmek isteniyorsa ama Tek Parça aktif kayıt varsa engelle
            if (!empty($partitionValue) && $activeFullEntry) {
                $statusLabel = match ($activeFullEntry->status) {
                    'draft' => 'taslak',
                    'submitted' => 'onay bekleyen',
                    'approved' => 'onaylanmış',
                    'rejected' => 'reddedilmiş',
                    default => $activeFullEntry->status
                };
                $msg = "Tüm işyerleri için {$statusLabel} tek parça hedef girişiniz bulunmaktadır (#{$activeFullEntry->id}). Parçalı veri girişi kaydedilemez.";
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }
                return back()->withInput()->withErrors(['partition_value' => $msg]);
            }

            // Tek Parça kayıt kaydedilmek isteniyorsa ama Parçalı aktif kayıtlar varsa engelle
            if (empty($partitionValue) && $activePartialEntries->isNotEmpty()) {
                $msg = 'Bu form için parçalı veri girişleriniz bulunmaktadır. Tek parça hedef girişi kaydedilemez.';
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }
                return back()->withInput()->withErrors(['partition_value' => $msg]);
            }
        }

        try {
            $entry = $this->formEntryService->saveEntry(
                $formTemplate,
                $request->user(),
                $request->entry_date,
                $request->rows,
                $status,
                $existingEntry,
                $partitionValue
            );
        } catch (\Exception $e) {
            return $this->handleSaveException($request, $e, 'store');
        }

        $actionName = $status === 'draft' ? 'form_entry.draft' : ($existingEntry ? 'form_entry.update' : 'form_entry.create');
        $dateFormatted = \Carbon\Carbon::parse($request->entry_date)->format('d.m.Y');
        $entryTitle = $entry->title ?: $formTemplate->name;
        $desc = $status === 'draft'
            ? "Taslak form kaydedildi: [{$entryTitle}] (Giriş Tarihi: {$dateFormatted})"
            : ($existingEntry
                ? "Taslak form tamamlandı ve onaya gönderildi: [{$entryTitle}] (Giriş Tarihi: {$dateFormatted})"
                : "Yeni form verisi oluşturuldu ve onaya gönderildi: [{$entryTitle}] (Giriş Tarihi: {$dateFormatted})");
        $this->activityLogService->log($actionName, $desc, $entry);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $status === 'draft' ? 'Taslak başarıyla kaydedildi.' : 'Veri girişi kaydedildi.',
                'entry_id' => $entry->id,
                'edit_url' => route('form-entries.edit', $entry),
                'update_url' => route('form-entries.update', $entry),
                'title' => $entry->title,
                'status' => $status,
                'saved_at' => now()->format('H:i:s'),
            ]);
        }

        if ($status === 'draft') {
            return redirect()->route('form-entries.edit', $entry)->with('success', 'Taslak başarıyla kaydedildi.');
        }

        if ($status === 'submitted') {
            $vars = $this->getFormNotificationVariables($entry);
            \App\Services\NotificationS::dispatch('form.submitted', $vars, $request->user(), route('form-entries.show', $entry));
        }

        return redirect()->route('form-entries.index')->with('success', 'Veri girişi kaydedildi.');
    }

    public function show(FormEntryM $formEntry)
    {
        $user = Auth::user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;
        $formEntry->loadMissing('user');

        $hasGlobalView = $this->permissionService->hasPermission($user, 'form_entries.view_all');
        $hasGroupView = $this->permissionService->hasPermission($user, 'form_entries.view_group');
        $isGroupManagerOfUser = $formEntry->user && $formEntry->user->group_id && $user->managedGroups()->where('groups.id', $formEntry->user->group_id)->exists();
        $isSameGroup = $formEntry->user && $formEntry->user->group_id && $user->group_id && (int) $user->group_id === (int) $formEntry->user->group_id;

        // Yetki ve Grup İzolasyonu Kontrolü
        if (
            $formEntry->user_id !== $user->id &&
            !$isSuperAdmin &&
            !$hasGlobalView &&
            !($hasGroupView && ($isGroupManagerOfUser || $isSameGroup))
        ) {
            abort(403);
        }

        // Başkasının verisine bakıyorsa logla
        if ($formEntry->user_id !== $user->id) {
            $formEntry->loadMissing(['template', 'user']);
            $tName = $formEntry->template?->name ?? 'Dinamik Form';
            $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
            $oName = $formEntry->user?->name ?? 'Kullanıcı';
            $this->activityLogService->log(
                'form_entry.view',
                "Başka kullanıcının form verisi görüntülendi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName})",
                $formEntry
            );
        }

        $formEntry->load([
            'template.fields',
            'rows.values',
            'user.group',
            'user.managedGroups',
            'user.role',
            'revisionRequests.reviewer',
            'revisionRequests.user',
            'approver.role',
            'versions.user',
            'children.rows',
            'children.user.group',
            'children.user.managedGroups',
            'children.user.role',
            'children.revisionRequests',
            'parent'
        ]);

        // Onay Yetkisi & Grup İzolasyonu Kontrolü (view_all yoksa yalnızca sorumlu olduğu grup onaylanabilir)
        $hasGlobalApprove = $this->permissionService->hasPermission($user, 'form_entries.approve');
        $hasGroupApprove = $this->permissionService->hasPermission($user, 'form_entries.approve_group');
        $hasTrueGlobalApprove = $hasGlobalView && $hasGlobalApprove;

        $isSelf = $formEntry->user_id === $user->id;
        $canApprove = (!$isSelf || $isSuperAdmin) && ($isSuperAdmin || $hasTrueGlobalApprove || (($hasGroupApprove || $hasGlobalApprove) && $isGroupManagerOfUser));

        // Onayı Geri Alma Yetkisi
        $canRevert = $canApprove && in_array($formEntry->status, ['approved', 'rejected']);

        // Revizyon Talebi Sistemi Kontrolü
        $formRevisionEnabled = SettingS::get('form_revision_enabled', true);
        $pendingRevision = $formEntry->revisionRequests->firstWhere('status', 'pending');
        $rejectedRevision = $formEntry->revisionRequests->where('status', 'rejected')->where('is_dismissed_by_user', false)->first();
        $approvedRevision = $formEntry->revisionRequests->firstWhere('status', 'approved');

        $canRequestRevision = $formRevisionEnabled && ($isSelf || $isSuperAdmin) && $formEntry->status === 'approved' && !$pendingRevision;

        // Revizyon Taleplerini Yönetme Yetkisi (Sistem Yöneticisi veya form_entries.manage_revision_requests yetkili Grup Yöneticisi)
        $hasManageRevision = $this->permissionService->hasPermission($user, 'form_entries.manage_revision_requests');
        $canManageRevision = ($isSuperAdmin || ($hasManageRevision && ($isGroupManagerOfUser || $hasTrueGlobalApprove))) && (!$isSelf || $isSuperAdmin);

        $canViewLogs = $this->permissionService->hasPermission($user, 'form_entries.view_logs');
        $canViewHistory = $isSuperAdmin || $this->permissionService->hasPermission($user, 'form_entries.view_history');
        $canViewApprover = $isSuperAdmin || $this->permissionService->hasPermission($user, 'form_entries.view_approver');
        $logs = collect();
        $historyLogs = collect();

        $pendingRevisionApprovers = !empty($pendingRevision)
            ? $this->resolvePendingApproverNames($formEntry, true, $isSuperAdmin)
            : [];
        $revisionWaitText = !empty($pendingRevision)
            ? $this->formatWaitingDuration($pendingRevision->created_at)
            : null;

        $pendingApprovalApprovers = ($formEntry->status === 'submitted' && empty($pendingRevision))
            ? $this->resolvePendingApproverNames($formEntry, false, $isSuperAdmin)
            : [];
        $approvalWaitText = ($formEntry->status === 'submitted' && empty($pendingRevision))
            ? $this->formatWaitingDuration($formEntry->submitted_at ?? $formEntry->updated_at)
            : null;

        $approvedByDisplayName = null;
        $approvedByLinkId = null;
        $approvalElapsedText = null;
        if ($formEntry->status === 'approved') {
            if ($formEntry->approver) {
                $approverIsSuperAdmin = ($formEntry->approver->role && $formEntry->approver->role->slug === 'sistem_yoneticisi')
                    || $this->permissionService->hasPermission($formEntry->approver, 'roles.manage')
                    || (int) $formEntry->approver->id === 1;

                if ($approverIsSuperAdmin && !$isSuperAdmin) {
                    $approvedByDisplayName = 'Yönetim';
                } else {
                    $approvedByDisplayName = $formEntry->approver->name;
                    $approvedByLinkId = $canViewApprover ? $formEntry->approver->id : null;
                }
            }

            if ($formEntry->approved_at) {
                $approvalElapsedText = $this->formatApprovalElapsedDuration(
                    $formEntry->submitted_at ?? $formEntry->created_at,
                    $formEntry->approved_at
                );
            }
        }

        // Onaya Gönderme ve Geri Çekme Yetkileri (Form sahibi veya Superadmin)
        $canSubmitApproval = ($isSelf || $isSuperAdmin) && $formEntry->status === 'draft';
        $canWithdraw = ($isSelf || $isSuperAdmin) && in_array($formEntry->status, ['draft', 'submitted']);

        // Konsolide form parçalarını toplu onaya gönderme yetkisi (Ana form zaten taslaksa ana form onaya gönderilirken tüm parçaları da gönderir; o yüzden sadece ana form submitted/approved iken taslak kalan parçalar için geçerlidir)
        $draftChildren = $formEntry->is_consolidated ? $formEntry->children->where('status', 'draft') : collect();
        $draftChildrenCount = $draftChildren->count();
        $canSubmitChildrenApproval = ($isSelf || $isSuperAdmin) && $formEntry->is_consolidated && $draftChildrenCount > 0 && $formEntry->status !== 'draft';

        // Mevcut konsolide forma sonradan eklenebilecek (henüz bağlanmamış) aynı kullanıcı+şablon parçaları
        $addableParts = ($formEntry->is_consolidated && $formEntry->status !== 'approved' && ($isSelf || $isSuperAdmin))
            ? FormEntryM::where('form_template_id', $formEntry->form_template_id)
                ->where('user_id', $formEntry->user_id)
                ->whereNotNull('partition_value')
                ->whereNull('parent_id')
                ->where('is_consolidated', false)
                ->with(['rows'])
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->get()
            : collect();

        if ($canViewLogs || $canViewHistory) {
            $baseLogsQuery = \App\Models\ActivityLogM::where('model_type', FormEntryM::class)
                ->where('model_id', $formEntry->id)
                ->with(['user.role', 'user.group'])
                ->orderBy('created_at', 'desc');

            if ($canViewLogs) {
                $logs = (clone $baseLogsQuery)->get();
            }

            if ($canViewHistory) {
                // Tarihçe modalı için görüntüleme (view) dışındaki gerçek işlem ve durum değişiklikleri
                $historyLogs = (clone $baseLogsQuery)
                    ->where('action', '!=', 'form_entry.view')
                    ->get();
            }
        }

        return view('form_entries.show', compact(
            'formEntry',
            'logs',
            'historyLogs',
            'canViewLogs',
            'canViewHistory',
            'canViewApprover',
            'canApprove',
            'canRevert',
            'canRequestRevision',
            'canManageRevision',
            'pendingRevision',
            'rejectedRevision',
            'approvedRevision',
            'formRevisionEnabled',
            'isSuperAdmin',
            'isSelf',
            'canSubmitApproval',
            'canWithdraw',
            'draftChildren',
            'draftChildrenCount',
            'canSubmitChildrenApproval',
            'addableParts',
            'pendingRevisionApprovers',
            'revisionWaitText',
            'pendingApprovalApprovers',
            'approvalWaitText',
            'approvedByDisplayName',
            'approvedByLinkId',
            'approvalElapsedText'
        ));
    }

    public function edit(FormEntryM $formEntry)
    {
        $user = Auth::user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        // Yetki kontrolü: Onaylanmışsa sadece Sistem Yöneticisi doğrudan düzenleyebilir.
        if ($formEntry->status === 'approved') {
            if (!$isSuperAdmin) {
                abort(403, 'Onaylanmış bir formu sadece Sistem Yöneticisi doğrudan düzenleyebilir. Düzenleme yapabilmek için lütfen form detayından "Düzenleme Talep Et (Revizyon)" butonunu kullanınız.');
            }
        } else {
            $hasGlobalView = $this->permissionService->hasPermission($user, 'form_entries.view_all');
            $hasGlobalApprove = $this->permissionService->hasPermission($user, 'form_entries.approve');
            $hasGroupApprove = $this->permissionService->hasPermission($user, 'form_entries.approve_group');
            $hasTrueGlobalApprove = $hasGlobalView && $hasGlobalApprove;
            $isGroupManagerOfUser = $formEntry->user && $formEntry->user->group_id && $user->managedGroups()->where('groups.id', $formEntry->user->group_id)->exists();

            if ($formEntry->user_id !== $user->id && !$isSuperAdmin && !$hasTrueGlobalApprove && !(($hasGroupApprove || $hasGlobalApprove) && $isGroupManagerOfUser)) {
                abort(403, 'Bu taslağı düzenleme yetkiniz yok.');
            }
        }

        // Snapshot alanlarını yükle
        $formEntry->load(['template.fields', 'rows.values', 'partitionField']);

        $formTemplate = $formEntry->template;
        $date = $formEntry->entry_date->format('Y-m-d');
        $existingEntry = $formEntry;
        $partitionValue = $formEntry->partition_value;
        $partitionField = !empty($partitionValue)
            ? ($formEntry->partitionField ?? $formTemplate->partitionField)
            : null;

        $masterDataTree = \App\Models\MasterDataTypeM::with('items')->get()->keyBy('id')->toArray();
        $currentUserScope = $this->getUserScope($user);
        $usersList = \App\Models\UserM::where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name', 'group_id'])->toArray();
        $rawPinned = $user->preferences['pinned_columns'][(string) $formTemplate->id] ?? [];
        if (is_array($rawPinned) && !isset($rawPinned['left']) && !isset($rawPinned['right'])) {
            $pinnedColumns = [
                'left' => array_map('intval', $rawPinned),
                'right' => [],
            ];
        } else {
            $pinnedColumns = [
                'left' => array_map('intval', $rawPinned['left'] ?? []),
                'right' => array_map('intval', $rawPinned['right'] ?? []),
            ];
        }

        return view('form_entries.create', compact('formTemplate', 'date', 'existingEntry', 'masterDataTree', 'currentUserScope', 'usersList', 'pinnedColumns', 'partitionField', 'partitionValue'));
    }

    public function update(Request $request, FormEntryM $formEntry)
    {
        $user = Auth::user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if ($formEntry->status === 'approved') {
            if (!$isSuperAdmin) {
                abort(403, 'Onaylanmış bir formu sadece Sistem Yöneticisi doğrudan güncelleyebilir.');
            }
        } else {
            $hasGlobalView = $this->permissionService->hasPermission($user, 'form_entries.view_all');
            $hasGlobalApprove = $this->permissionService->hasPermission($user, 'form_entries.approve');
            $hasGroupApprove = $this->permissionService->hasPermission($user, 'form_entries.approve_group');
            $hasTrueGlobalApprove = $hasGlobalView && $hasGlobalApprove;
            $isGroupManagerOfUser = $formEntry->user && $formEntry->user->group_id && $user->managedGroups()->where('groups.id', $formEntry->user->group_id)->exists();

            if ($formEntry->user_id !== $user->id && !$isSuperAdmin && !$hasTrueGlobalApprove && !(($hasGroupApprove || $hasGlobalApprove) && $isGroupManagerOfUser)) {
                abort(403, 'Bu kaydı güncelleme yetkiniz yok.');
            }
        }

        if ($request->has('rows_json') && is_string($request->rows_json)) {
            $decoded = json_decode($request->rows_json, true);
            if (is_array($decoded)) {
                $request->merge(['rows' => $decoded]);
            }
        }

        $request->validate([
            'entry_date' => 'required|date',
            'rows' => 'required|array',
            'action' => 'required|in:draft,submit'
        ]);

        // Düzenleme öncesi mevcut alan değerlerini haritalandır (Detaylı Diff / Audit Trail için)
        $formEntry->loadMissing(['template.fields', 'rows.values']);
        $fieldsMap = $formEntry->template->fields->pluck('label', 'id')->toArray();

        $oldRowsData = [];
        foreach ($formEntry->rows as $rIdx => $r) {
            foreach ($r->values as $v) {
                $oldRowsData[$rIdx][$v->form_field_id] = $v->value;
            }
        }

        $status = $request->action === 'submit' ? 'submitted' : 'draft';
        $partitionValue = $request->filled('partition_value')
            ? trim($request->input('partition_value'))
            : $formEntry->partition_value;

        // Onaya gönderme durumunda zorunlu alan ve bağlı (cascading) master_data doğrulaması (Backend koruması)
        if ($status === 'submitted') {
            $validationErrors = $this->formEntryService->validateRowsForSubmission(
                $formEntry->template,
                $request->rows,
                $partitionValue,
                $formEntry->partition_field_id ?: $formEntry->template?->partition_field_id
            );

            if (!empty($validationErrors)) {
                return back()->withInput()->withErrors([
                    'rows' => $this->formEntryService->formatValidationErrorsForFlash($validationErrors)
                ]);
            }
        }
        if ($formEntry->status === 'approved' && $isSuperAdmin) {
            $status = 'approved';
        }

        try {
            $this->formEntryService->saveEntry(
                $formEntry->template,
                $formEntry->user,
                $request->entry_date,
                $request->rows,
                $status,
                $formEntry,
                $partitionValue
            );

            if ($formEntry->is_consolidated) {
                $this->formEntryService->syncConsolidatedParentToChildren($formEntry, $status);
            }
        } catch (\Exception $e) {
            return $this->handleSaveException($request, $e, 'update');
        }

        // Değişiklikleri kalem kalem tespit et (Field-level diffing)
        $formEntry->load('rows.values');
        $fieldDiffs = [];
        foreach ($formEntry->rows as $rIdx => $newRow) {
            $rowNum = $rIdx + 1;
            foreach ($newRow->values as $newVal) {
                $fId = $newVal->form_field_id;
                $fLabel = $fieldsMap[$fId] ?? "Alan #{$fId}";
                $oldVal = $oldRowsData[$rIdx][$fId] ?? '';
                $currVal = $newVal->value ?? '';
                if ((string) $oldVal !== (string) $currVal) {
                    $oldDisplay = $oldVal === '' ? '(Boş)' : $oldVal;
                    $currDisplay = $currVal === '' ? '(Boş)' : $currVal;
                    $fieldDiffs[] = "Satır {$rowNum} [{$fLabel}]: '{$oldDisplay}' ➔ '{$currDisplay}'";
                }
            }
        }

        $formEntry->loadMissing(['template', 'user']);
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        $totalDiffs = count($fieldDiffs);
        $logDesc = "Form verisi düzenlendi ve güncellendi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}).";
        if ($totalDiffs > 0) {
            $logDesc .= " (Toplam {$totalDiffs} alan değiştirildi).";
            if ($totalDiffs > 50) {
                $sampleDiffs = array_slice($fieldDiffs, 0, 50);
                $logDesc .= "\nDeğiştirilen Alanlar:\n• " . implode("\n• ", $sampleDiffs) . "\n• ...ve " . ($totalDiffs - 50) . " alan daha güncellendi.";
            } else {
                $logDesc .= "\nDeğiştirilen Alanlar:\n• " . implode("\n• ", $fieldDiffs);
            }
        }

        $this->activityLogService->log('form_entry.update', $logDesc, $formEntry);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $status === 'draft' ? 'Taslak başarıyla güncellendi.' : 'Veri başarıyla güncellendi.',
                'entry_id' => $formEntry->id,
                'title' => $formEntry->title,
                'edit_url' => route('form-entries.edit', $formEntry),
                'update_url' => route('form-entries.update', $formEntry),
                'status' => $status,
                'saved_at' => now()->format('H:i:s'),
            ]);
        }

        if ($status === 'submitted') {
            $vars = $this->getFormNotificationVariables($formEntry);
            \App\Services\NotificationS::dispatch('form.submitted', $vars, $formEntry->user, route('form-entries.show', $formEntry));
        }

        if ($status === 'draft') {
            return redirect()->route('form-entries.edit', $formEntry)->with('success', 'Taslak başarıyla güncellendi.');
        }

        return redirect()->route('form-entries.show', $formEntry)->with('success', 'Veri başarıyla güncellendi.');
    }

    public function review(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        // Yetki ve Grup İzolasyonu Kontrolü (Model 1)
        $hasGlobalView = $this->permissionService->hasPermission($user, 'form_entries.view_all');
        $hasGlobalApprove = $this->permissionService->hasPermission($user, 'form_entries.approve');
        $hasGroupApprove = $this->permissionService->hasPermission($user, 'form_entries.approve_group');
        $hasTrueGlobalApprove = $hasGlobalView && $hasGlobalApprove;
        $isGroupManagerOfUser = $formEntry->user && $formEntry->user->group_id && $user->managedGroups()->where('groups.id', $formEntry->user->group_id)->exists();

        if (!$isSuperAdmin && !$hasTrueGlobalApprove && !(($hasGroupApprove || $hasGlobalApprove) && $isGroupManagerOfUser)) {
            abort(403, 'Sadece sorumlu olduğunuz departman/gruptaki personellerin form girişlerini onaylama veya reddetme yetkiniz bulunmaktadır.');
        }

        // Kendi formunu onaylama engeli
        if ($formEntry->user_id === $user->id && !$isSuperAdmin) {
            abort(403, 'Kendi doldurduğunuz form girişini onaylayamaz veya reddedemezsiniz.');
        }

        $request->validate([
            'status' => 'required|in:approved,rejected',
            'rejection_reason' => 'required_if:status,rejected|nullable|string|min:3'
        ], [
            'rejection_reason.required_if' => 'Formu reddederken lütfen personele iletilmek üzere geçerli bir red gerekçesi belirtiniz.',
            'rejection_reason.min' => 'Red gerekçesi en az 3 karakter olmalıdır.',
        ]);

        $formEntry->status = $request->status;
        if ($request->status === 'rejected') {
            $formEntry->rejection_reason = $request->rejection_reason;
            $formEntry->approved_at = null;
            $formEntry->approved_by = $user->id; // Reddeden yönetici
        } else if ($request->status === 'approved') {
            $formEntry->approved_at = now();
            $formEntry->approved_by = $user->id;
            $formEntry->rejection_reason = null;
        }
        $formEntry->save();

        $formEntry->loadMissing(['template', 'user']);
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        if ($request->status === 'approved') {
            $this->activityLogService->log(
                'form_entry.approved',
                "Form girişi incelendi ve ONAYLANDI. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id})",
                $formEntry
            );

            // Eğer konsolide bir ana form onaylanıyorsa, altındaki tüm parçaları da kaskat onayla
            if ($formEntry->is_consolidated) {
                foreach ($formEntry->children as $child) {
                    $child->status = 'approved';
                    $child->approved_at = now();
                    $child->approved_by = $user->id;
                    $child->rejection_reason = null;
                    $child->save();

                    $this->activityLogService->log(
                        'form_entry.approved',
                        "Konsolide ana form (#{$formEntry->id}) onaylandığı için bu parça da otomatik ONAYLANDI.",
                        $child
                    );
                    app(\App\Services\KpiTargetS::class)->recalculateForEntry($child);
                }
            } elseif (!empty($formEntry->parent_id)) {
                // Birleştirilmiş forma bağlı bir alt parça yeniden onaylandıysa konsolide ana formun satırlarını güncelle
                $parentEntry = FormEntryM::find($formEntry->parent_id);
                if ($parentEntry && $parentEntry->is_consolidated) {
                    $this->formEntryService->rebuildConsolidatedParentRows($parentEntry);
                    $pLabel = $formEntry->partition_value ?: "#{$formEntry->id}";
                    $this->activityLogService->log(
                        'form_entry.update',
                        "[{$pLabel}] parçası (#{$formEntry->id}) yeniden onaylandığı için konsolide ana form (#{$parentEntry->id}) güncel onaylı verilerle senkronize edildi.",
                        $parentEntry
                    );
                    app(\App\Services\KpiTargetS::class)->recalculateForEntry($parentEntry);
                }
            }

            // KPI Hedef Gerçekleşmelerini Anlık Güncelle
            app(\App\Services\KpiTargetS::class)->recalculateForEntry($formEntry);

            $vars = $this->getFormNotificationVariables($formEntry);
            \App\Services\NotificationS::dispatch('form.approved', $vars, $formEntry->user, route('form-entries.show', $formEntry));
        } elseif ($request->status === 'rejected') {
            $this->activityLogService->log(
                'form_entry.rejected',
                "Form girişi REDDEDİLDİ. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}). Gerekçe: " . $request->rejection_reason,
                $formEntry
            );

            // Reddedildiğinde de hedefleri güncelle (daha önce onaylıysa geri alsın)
            app(\App\Services\KpiTargetS::class)->recalculateForEntry($formEntry);

            $vars = array_merge($this->getFormNotificationVariables($formEntry), [
                'rejection_reason' => $formEntry->rejection_reason,
            ]);
            \App\Services\NotificationS::dispatch('form.rejected', $vars, $formEntry->user, route('form-entries.show', $formEntry));
        }

        return redirect()->route('form-entries.show', $formEntry)->with('success', 'Form onay durumu başarıyla güncellendi.');
    }

    /**
     * Onayı veya Reddi Geri Al (İncelemeye Çek)
     */
    public function revertReview(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        $hasGlobalView = $this->permissionService->hasPermission($user, 'form_entries.view_all');
        $hasGlobalApprove = $this->permissionService->hasPermission($user, 'form_entries.approve');
        $hasGroupApprove = $this->permissionService->hasPermission($user, 'form_entries.approve_group');
        $hasTrueGlobalApprove = $hasGlobalView && $hasGlobalApprove;
        $isGroupManagerOfUser = $formEntry->user && $formEntry->user->group_id && $user->managedGroups()->where('groups.id', $formEntry->user->group_id)->exists();

        if (!$isSuperAdmin && !$hasTrueGlobalApprove && !(($hasGroupApprove || $hasGlobalApprove) && $isGroupManagerOfUser)) {
            abort(403, 'Bu formun onay durumunu geri alma yetkiniz bulunmamaktadır.');
        }

        if (!in_array($formEntry->status, ['approved', 'rejected'])) {
            return back()->with('error', 'Sadece onaylanmış veya reddedilmiş formların onayı geri alınabilir.');
        }

        $prevStatus = $formEntry->status;
        $formEntry->loadMissing(['template', 'user', 'approvedBy']);
        $prevApprovedBy = $formEntry->approvedBy;
        $prevApprovedById = $formEntry->approved_by;

        $formEntry->status = 'submitted';
        $formEntry->submitted_at = now();
        $formEntry->approved_at = null;
        $formEntry->approved_by = null;
        $formEntry->rejection_reason = null;
        $formEntry->save();

        if ($formEntry->is_consolidated) {
            foreach ($formEntry->children as $child) {
                $child->status = 'submitted';
                $child->submitted_at = now();
                $child->approved_at = null;
                $child->approved_by = null;
                $child->save();

                $this->activityLogService->log(
                    'form_entry.revert',
                    "Konsolide ana form (#{$formEntry->id}) onayı geri alındığı için bu parçanın (#{$child->id}) onayı da geri alındı.",
                    $child
                );
                app(\App\Services\KpiTargetS::class)->recalculateForEntry($child);
            }
        }

        if ($prevStatus === 'approved') {
            // KPI gerçekleşmelerini geri çek (actuals düşürülür)
            app(\App\Services\KpiTargetS::class)->recalculateForEntry($formEntry);
        }

        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        if ($prevApprovedBy && $prevApprovedById && $prevApprovedById !== $user->id) {
            $logMsg = "{$user->name} tarafından {$prevApprovedBy->name} adına form onay/red kararı geri alındı. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}). Form durumu tekrar 'Onay Bekliyor (submitted)' seviyesine çekildi.";
        } else {
            $logMsg = "Form onay/red kararı geri alındı. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}). Form durumu tekrar 'Onay Bekliyor (submitted)' seviyesine çekildi.";
        }

        $this->activityLogService->log(
            'form_entry.revert',
            $logMsg,
            $formEntry
        );

        return redirect()->route('form-entries.show', $formEntry)->with('success', 'Form durumu başarıyla geri alındı ve form tekrar onay bekliyor durumuna getirildi.');
    }

    /**
     * Parçalı form girişlerini tek bir konsolide form altında birleştirir.
     */
    public function consolidate(Request $request)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if (!$isSuperAdmin && !$this->permissionService->hasPermission($user, 'form_entries.consolidate')) {
            abort(403, 'Form parçalarını birleştirme yetkiniz bulunmamaktadır.');
        }

        $request->validate([
            'entry_ids' => 'required|array|min:1',
            'entry_ids.*' => 'required|integer|exists:form_entries,id'
        ], [
            'entry_ids.required' => 'Birleştirilecek formlar seçilmelidir.',
            'entry_ids.min' => 'En az 1 adet parçalı form seçilmelidir.'
        ]);

        // Kullanıcı yetki ve mülkiyet kontrolü: Superadmin değilse sadece kendi girdiği parçaları birleştirebilir
        if (!$isSuperAdmin) {
            $otherUserEntries = FormEntryM::whereIn('id', $request->entry_ids)
                ->where('user_id', '!=', $user->id)
                ->count();
            if ($otherUserEntries > 0) {
                abort(403, 'Yalnızca kendi adınıza girilmiş parçalı formları birleştirebilirsiniz.');
            }
        }

        try {
            $parent = $this->formEntryService->consolidateEntries($request->entry_ids, $user);

            if ($parent->wasRecentlyCreated) {
                $this->activityLogService->log(
                    'form_entry.consolidated',
                    "Parçalı formlar konsolide edildi ve #{$parent->id} numaralı birleştirilmiş ana form oluşturuldu.",
                    $parent
                );

                return redirect()->route('form-entries.show', $parent)
                    ->with('success', "Seçilen " . count($request->entry_ids) . " parçalı kayıt başarıyla birleştirildi ve #{$parent->id} numaralı konsolide form oluşturuldu.");
            }

            $this->activityLogService->log(
                'form_entry.consolidated',
                "Mevcut #{$parent->id} numaralı konsolide forma " . count($request->entry_ids) . " adet ek parça eklendi.",
                $parent
            );

            return redirect()->route('form-entries.show', $parent)
                ->with('success', "Seçilen " . count($request->entry_ids) . " adet ek parça mevcut #{$parent->id} numaralı konsolide formunuza başarıyla eklendi.");
        } catch (\Exception $e) {
            return back()->with('error', 'Birleştirme sırasında bir hata oluştu: ' . $e->getMessage());
        }
    }

    /**
     * Konsolide formu çözer/dağıtır ve parçaları bağımsız hale getirir.
     */
    public function dissolve(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if (!$isSuperAdmin && !$this->permissionService->hasPermission($user, 'form_entries.consolidate')) {
            abort(403, 'Konsolide formları dağıtma yetkiniz bulunmamaktadır.');
        }

        if ($formEntry->user_id !== $user->id && !$isSuperAdmin) {
            abort(403, 'Yalnızca kendi konsolide formunuzu dağıtabilirsiniz.');
        }

        try {
            $childCount = $formEntry->children()->count();
            $this->formEntryService->dissolveConsolidation($formEntry, $user);

            $this->activityLogService->log(
                'form_entry.dissolved',
                "Konsolide form (#{$formEntry->id}) dağıtıldı. Toplam {$childCount} parça bağımsız kayda dönüştürüldü.",
                $formEntry
            );

            return redirect()->route('form-entries.index')
                ->with('success', "Konsolide form başarıyla dağıtıldı. Dahil olan {$childCount} parça bağımsız kayıtlara dönüştürüldü.");
        } catch (\Exception $e) {
            return back()->with('error', 'Konsolidasyon dağıtılırken bir hata oluştu: ' . $e->getMessage());
        }
    }

    /**
     * Taslak halindeki formu doğrudan show sayfasından onaya gönderir.
     */
    public function submitApproval(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if ($formEntry->user_id !== $user->id && !$isSuperAdmin) {
            abort(403, 'Bu formu sadece formu oluşturan kullanıcı veya Sistem Yöneticisi onaya gönderebilir.');
        }

        if ($formEntry->status !== 'draft') {
            return back()->with('error', 'Sadece taslak durumundaki formlar onaya gönderilebilir.');
        }

        // Zorunlu alan kontrolü (koşullu zorunlu alanlar ve konsolide taslak parçalar dahil)
        $validationErrors = [];
        if ($formEntry->is_consolidated) {
            $formEntry->loadMissing(['children.template.fields.masterDataType', 'children.rows.values']);
            $draftChildren = $formEntry->children->where('status', 'draft');
            if ($draftChildren->isNotEmpty()) {
                foreach ($draftChildren as $child) {
                    $validationErrors = array_merge(
                        $validationErrors,
                        $this->formEntryService->validateEntryForSubmission($child)
                    );
                }
            } else {
                $validationErrors = $this->formEntryService->validateEntryForSubmission($formEntry);
            }
        } else {
            $validationErrors = $this->formEntryService->validateEntryForSubmission($formEntry);
        }

        if (!empty($validationErrors)) {
            return back()->withErrors(
                $this->formEntryService->formatValidationErrorsForFlash($validationErrors, (bool) $formEntry->is_consolidated)
            );
        }

        $formEntry->status = 'submitted';
        $formEntry->submitted_at = now();
        $formEntry->save();

        if ($formEntry->is_consolidated) {
            foreach ($formEntry->children->where('status', 'draft') as $child) {
                $child->status = 'submitted';
                $child->submitted_at = now();
                $child->save();

                $pName = $child->partition_value ?: "#{$child->id}";
                $this->activityLogService->log(
                    'form_entry.submit',
                    "Konsolide ana form (#{$formEntry->id}) onaya gönderildiği için [{$pName}] parçası (#{$child->id}) da onaya gönderildi.",
                    $child
                );
            }
        }

        $formEntry->loadMissing(['template', 'user']);
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        $this->activityLogService->log(
            'form_entry.submit',
            "Form detay sayfasından onaya gönderildi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id})",
            $formEntry
        );

        $vars = $this->getFormNotificationVariables($formEntry);
        \App\Services\NotificationS::dispatch('form.submitted', $vars, $formEntry->user, route('form-entries.show', $formEntry));

        return redirect()->route('form-entries.show', $formEntry)->with('success', 'Form başarıyla onaya gönderildi.');
    }

    /**
     * Konsolide ana forma bağlı olan taslak durumundaki parçaları doğrudan bu ekrandan onaya gönderir.
     */
    public function submitChildrenApproval(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if ($formEntry->user_id !== $user->id && !$isSuperAdmin) {
            abort(403, 'Bu formun parçalarını sadece formu oluşturan kullanıcı veya Sistem Yöneticisi onaya gönderebilir.');
        }

        if (!$formEntry->is_consolidated) {
            return back()->with('error', 'Bu form konsolide bir ana form değildir.');
        }

        $formEntry->loadMissing(['children.template.fields.masterDataType', 'children.rows.values', 'children.user']);

        // Eğer tek bir child_id parametresi gönderilmişse sadece o parçayı, gönderilmemişse tüm taslak parçaları filtrele
        $targetChildren = $formEntry->children->where('status', 'draft');
        if ($request->filled('child_id')) {
            $targetChildren = $targetChildren->where('id', (int) $request->input('child_id'));
        }

        if ($targetChildren->isEmpty()) {
            return back()->with('info', 'Onaya gönderilecek taslak durumda bir form parçası bulunamadı.');
        }

        // Hiçbir parçanın durumunu değiştirmeden önce tüm taslak parçalardaki zorunlu alanları doğrula
        $validationErrors = [];
        foreach ($targetChildren as $child) {
            $validationErrors = array_merge(
                $validationErrors,
                $this->formEntryService->validateEntryForSubmission($child)
            );
        }

        if (!empty($validationErrors)) {
            return back()->withErrors(
                $this->formEntryService->formatValidationErrorsForFlash($validationErrors, true)
            );
        }

        $submittedCount = 0;
        $submittedNames = [];

        foreach ($targetChildren as $child) {
            $child->status = 'submitted';
            $child->submitted_at = now();
            $child->save();

            $pName = $child->partition_value ?: "#{$child->id}";
            $submittedNames[] = $pName;
            $submittedCount++;

            $this->activityLogService->log(
                'form_entry.submit',
                "Konsolide ana form (#{$formEntry->id}) detay sayfasından [{$pName}] parçası (#{$child->id}) doğrudan onaya gönderildi.",
                $child
            );

            $vars = $this->getFormNotificationVariables($child);
            \App\Services\NotificationS::dispatch('form.submitted', $vars, $child->user, route('form-entries.show', $child));
        }

        // Ana formun durumu da draft ise onu da submitted yap
        if ($formEntry->status === 'draft') {
            $formEntry->status = 'submitted';
            $formEntry->submitted_at = now();
            $formEntry->save();
        }

        $namesList = implode(', ', $submittedNames);
        return redirect()->route('form-entries.show', $formEntry)
            ->with('success', "Başarıyla {$submittedCount} adet taslak parça ({$namesList}) onaya gönderildi.");
    }

    /**
     * Formu onay sürecinden geri çeker (taslağa alır) veya taslak kaydını sistemden geri çeker (siler).
     */
    public function withdraw(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if ($formEntry->user_id !== $user->id && !$isSuperAdmin) {
            abort(403, 'Bu formu sadece formu oluşturan kullanıcı veya Sistem Yöneticisi geri çekebilir.');
        }

        $formEntry->loadMissing(['template', 'user']);
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';
        $entryId = $formEntry->id;

        // 1. Durum: Form onay bekliyorsa (submitted) -> Onay sürecinden geri çekip tekrar taslak yapar
        if ($formEntry->status === 'submitted') {
            $formEntry->status = 'draft';
            $formEntry->submitted_at = null;
            $formEntry->save();

            if ($formEntry->is_consolidated) {
                foreach ($formEntry->children as $child) {
                    if ($child->status === 'submitted') {
                        $child->status = 'draft';
                        $child->submitted_at = null;
                        $child->save();

                        $this->activityLogService->log(
                            'form_entry.withdrawn',
                            "Konsolide ana form (#{$formEntry->id}) geri çekildiği için [{$child->partition_value}] parçası (#{$child->id}) da taslağa alındı.",
                            $child
                        );
                    }
                }
            }

            $this->activityLogService->log(
                'form_entry.withdrawn',
                "Form onay sürecinden geri çekildi ve tekrar taslak durumuna alındı. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$entryId})",
                $formEntry
            );

            return redirect()->route('form-entries.show', $formEntry)->with('success', 'Form onay sürecinden başarıyla geri çekildi ve taslak durumuna alındı. Dilediğiniz gibi düzenleyebilirsiniz.');
        }

        // 2. Durum: Form taslak durumundaysa (draft) -> Taslağı siler
        if ($formEntry->status === 'draft') {
            $formEntryName = $tName;
            if ($formEntry->is_consolidated) {
                // Parçaların parent_id bağlantısını sıfırla ki alt parçalar bağımsız taslak olarak kalsın
                $formEntry->children()->update(['parent_id' => null]);
            }
            $formEntry->rows()->delete();
            $formEntry->delete();

            $this->activityLogService->log(
                'form_entry.draft_deleted',
                "Taslak form silindi. Form: [{$formEntryName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Kayıt ID: #{$entryId})",
                null
            );

            return redirect()->route('form-entries.index')->with('success', 'Taslak form başarıyla silindi.');
        }

        return back()->with('error', 'Sadece taslak veya onay bekleyen formlar bu işlemi yapabilir.');
    }

    /**
     * Personel: Onaylı Form İçin Düzenleme (Revizyon) Talebi İlet
     */
    public function requestRevision(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if (!SettingS::get('form_revision_enabled', true)) {
            abort(403, 'Form revizyon / düzenleme talebi özelliği sistem genelinde kapatılmıştır.');
        }

        if ($formEntry->user_id !== $user->id && !$isSuperAdmin) {
            abort(403, 'Sadece kendi formunuz için düzenleme talebinde bulunabilirsiniz.');
        }

        if ($formEntry->status !== 'approved') {
            return back()->with('error', 'Sadece onaylanmış formlar için düzenleme (revizyon) talebinde bulunabilirsiniz.');
        }

        // Bekleyen talep var mı?
        $pending = $formEntry->revisionRequests()->where('status', 'pending')->first();
        if ($pending) {
            return back()->with('warning', 'Bu form için zaten inceleme bekleyen bir revizyon talebiniz bulunmaktadır.');
        }

        $request->validate([
            'reason' => 'required|string|min:5|max:1000',
        ], [
            'reason.required' => 'Lütfen düzenleme (revizyon) gerekçesini belirtiniz.',
            'reason.min' => 'Gerekçe en az 5 karakter olmalıdır.',
        ]);

        $revRequest = FormRevisionRequestM::create([
            'form_entry_id' => $formEntry->id,
            'user_id' => $user->id,
            'reason' => $request->reason,
            'status' => 'pending',
        ]);

        $formEntry->loadMissing(['user.group', 'template']);
        $owner = $formEntry->user;
        $groupId = $owner?->group_id ?? $user->group_id;
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $owner?->name ?? 'Kullanıcı';

        $this->activityLogService->log(
            'form_entry.revision_requested',
            "Form için düzenleme (revizyon) talebi iletildi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}). Gerekçe: " . $request->reason,
            $formEntry
        );

        $vars = array_merge($this->getFormNotificationVariables($formEntry), [
            'user_name' => $user->name,
            'requester_name' => $user->name,
            'revision_reason' => $request->reason,
            'entry_date' => $eDate,
            'group_id' => $groupId,
        ]);

        \App\Services\NotificationS::dispatch('form.revision_requested', $vars, $user, route('form-entries.show', $formEntry));

        return redirect()->route('form-entries.show', $formEntry)->with('success', 'Düzenleme talebiniz yöneticinize iletilmiştir. Onaylandığında form düzenlemeye açılacaktır.');
    }

    /**
     * Yönetici / Admin: Düzenleme Talebini Onayla veya Reddet
     */
    public function reviewRevision(Request $request, FormRevisionRequestM $revisionRequest)
    {
        $user = $request->user();
        $formEntry = $revisionRequest->formEntry;
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        $hasManageRevision = $this->permissionService->hasPermission($user, 'form_entries.manage_revision_requests');
        $hasGlobalView = $this->permissionService->hasPermission($user, 'form_entries.view_all');
        $hasGlobalApprove = $this->permissionService->hasPermission($user, 'form_entries.approve');
        $hasTrueGlobalApprove = $hasGlobalView && $hasGlobalApprove;
        $isGroupManagerOfUser = $formEntry->user && $formEntry->user->group_id && $user->managedGroups()->where('groups.id', $formEntry->user->group_id)->exists();

        if (!$isSuperAdmin && !($hasManageRevision && ($isGroupManagerOfUser || $hasTrueGlobalApprove))) {
            abort(403, 'Düzenleme taleplerini değerlendirme yetkiniz bulunmamaktadır.');
        }

        $request->validate([
            'action' => 'required|in:approve,reject',
            'rejection_reason' => 'required_if:action,reject|nullable|string|min:3|max:1000',
        ], [
            'rejection_reason.required_if' => 'Düzenleme talebini reddederken red gerekçesi belirtilmesi zorunludur.',
            'rejection_reason.min' => 'Red gerekçesi en az 3 karakter olmalıdır.',
        ]);

        $formEntry->loadMissing(['template', 'user']);
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        if ($request->action === 'approve') {
            $revisionRequest->update([
                'status' => 'approved',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            // Formun onayını kaldır ve taslak (düzenlenebilir) duruma al; kullanıcı düzenleyip tekrar onaya gönderene kadar onay bekliyor sayılmasın
            $formEntry->status = 'draft';
            $formEntry->submitted_at = null;
            $formEntry->approved_at = null;
            $formEntry->approved_by = null;
            $formEntry->save();

            // Eğer konsolide ana formda düzenleme talebi onaylandıysa tüm bağlı parçaları da düzenlemeye aç
            if ($formEntry->is_consolidated) {
                $formEntry->loadMissing('children');
                foreach ($formEntry->children as $child) {
                    if ($child->status === 'approved') {
                        $child->status = 'draft';
                        $child->submitted_at = null;
                        $child->approved_at = null;
                        $child->approved_by = null;
                        $child->save();

                        $this->activityLogService->log(
                            'form_entry.revision_approved',
                            "Konsolide ana form (#{$formEntry->id}) düzenleme talebi onaylandığı için bu parça da düzenlemeye açıldı.",
                            $child
                        );
                    }
                }
            }

            // KPI hedeflerini geçici olarak güncelle (onay kalktı)
            app(\App\Services\KpiTargetS::class)->recalculateForEntry($formEntry);

            $this->activityLogService->log(
                'form_entry.revision_approved',
                "Form düzenleme (revizyon) talebi onaylandı. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}). Form personel için düzenlemeye açıldı.",
                $formEntry
            );

            $vars = $this->getFormNotificationVariables($formEntry);
            \App\Services\NotificationS::dispatch('form.revision_approved', $vars, $formEntry->user, route('form-entries.edit', $formEntry));

            return redirect()->route('form-entries.show', $formEntry)->with('success', 'Düzenleme talebi onaylandı. Form kullanıcının düzenlemesine açıldı.');
        } else {
            $revisionRequest->update([
                'status' => 'rejected',
                'rejection_reason' => $request->rejection_reason,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'is_dismissed_by_user' => false,
            ]);

            $this->activityLogService->log(
                'form_entry.revision_rejected',
                "Form düzenleme talebi reddedildi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}). Red Gerekçesi: " . $request->rejection_reason,
                $formEntry
            );

            $vars = array_merge($this->getFormNotificationVariables($formEntry), [
                'rejection_reason' => $request->rejection_reason,
            ]);
            \App\Services\NotificationS::dispatch('form.revision_rejected', $vars, $formEntry->user, route('form-entries.show', $formEntry));

            return redirect()->route('form-entries.show', $formEntry)->with('success', 'Düzenleme talebi reddedildi.');
        }
    }

    /**
     * Personel: Reddedilen Revizyon Uyarısını Kapat (Gizle)
     */
    public function dismissRevisionRejection(FormRevisionRequestM $revisionRequest)
    {
        $user = Auth::user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        if ($revisionRequest->user_id !== $user->id && !$isSuperAdmin) {
            abort(403);
        }

        $revisionRequest->update(['is_dismissed_by_user' => true]);

        return back()->with('info', 'Bilgilendirme kapatıldı.');
    }

    /**
     * Personel / Sistem Yöneticisi: Bekleyen düzenleme (revizyon) talebini geri çeker ve bildirimleri temizler.
     */
    public function cancelRevisionRequest(Request $request, FormRevisionRequestM $revisionRequest)
    {
        $user = $request->user() ?? Auth::user();
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;
        $formEntry = $revisionRequest->formEntry;

        if (!$formEntry) {
            abort(404);
        }

        if ($revisionRequest->user_id !== $user->id && $formEntry->user_id !== $user->id && !$isSuperAdmin) {
            abort(403, 'Bu düzenleme talebini geri çekme yetkiniz bulunmamaktadır.');
        }

        if ($revisionRequest->status !== 'pending') {
            return back()->with('error', 'Bu düzenleme talebi zaten değerlendirildiği için geri çekilemez.');
        }

        // Bu talep için gönderilmiş uygulama içi zil bildirimlerini geri çek
        try {
            $since = $revisionRequest->created_at ? $revisionRequest->created_at->copy()->subSeconds(5) : now()->subHour();
            $candidateNotifications = DB::table('notifications')
                ->where('type', \App\Notifications\DynamicNotification::class)
                ->where('created_at', '>=', $since)
                ->get(['id', 'data']);

            $idsToDelete = [];
            $pattern = '#/form-entries/' . preg_quote((string) $formEntry->id, '#') . '(?:$|[?\#])#';
            foreach ($candidateNotifications as $nRow) {
                $payload = is_string($nRow->data) ? json_decode($nRow->data, true) : (array) $nRow->data;
                $actionUrl = (string) ($payload['actionUrl'] ?? '');
                if ($actionUrl !== '' && preg_match($pattern, $actionUrl)) {
                    $idsToDelete[] = $nRow->id;
                }
            }

            if (!empty($idsToDelete)) {
                DB::table('notifications')->whereIn('id', $idsToDelete)->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('Düzenleme talebi bildirim temizleme uyarısı: ' . $e->getMessage());
        }

        $formEntry->loadMissing(['template', 'user']);
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        $revisionRequest->delete();

        $this->activityLogService->log(
            'form_entry.revision_cancelled',
            "Bekleyen düzenleme talebi geri çekildi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id}).",
            $formEntry
        );

        return redirect()->route('form-entries.show', $formEntry)->with('success', 'Düzenleme talebiniz başarıyla geri çekildi.');
    }

    public function destroy(Request $request, FormEntryM $formEntry)
    {
        $user = $request->user();
        $canDelete = $this->permissionService->hasPermission($user, 'form_entries.delete')
            || ($formEntry->user_id === $user->id && $formEntry->status === 'draft');

        if (!$canDelete) {
            abort(403, 'Form kaydını silme yetkiniz yok.');
        }

        $formEntry->loadMissing(['template', 'user']);
        $template = $formEntry->template;
        $wasApproved = $formEntry->status === 'approved';
        $entryYear = intval($formEntry->entry_date->format('Y'));
        $templateId = $formEntry->form_template_id;
        $formEntryId = $formEntry->id;
        $tName = $template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        $this->activityLogService->log(
            'form_entry.delete',
            "Form verisi (tüm satırlarıyla birlikte) silindi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Kayıt ID: #{$formEntryId})",
            $formEntry
        );

        \App\Services\NotificationS::dispatch('form.deleted', [
            'form_name' => $template->name,
        ]);

        $formEntry->delete();

        if ($wasApproved) {
            $targets = \App\Models\KpiTargetM::where('form_template_id', $templateId)
                ->where('target_year', $entryYear)
                ->where('status', 'active')
                ->get();
            $kpiS = app(\App\Services\KpiTargetS::class);
            foreach ($targets as $target) {
                $kpiS->calculateTargetRealization($target);
            }
        }

        $previousUrl = $request->headers->get('referer') ?? url()->previous();
        // Eğer silinen kaydın kendi show detay sayfasındaysa form-entries.index sayfasına yönlendir
        if ($previousUrl && str_contains($previousUrl, '/form-entries/' . $formEntryId)) {
            return redirect()->route('form-entries.index')->with('success', 'Veri kaydı başarıyla silindi.');
        }

        // Kullanıcı form-entries listesindeyse veya başka bir sayfadaysa aynı sayfada kal
        return redirect()->back(fallback: route('form-entries.index'))->with('success', 'Veri kaydı başarıyla silindi.');
    }

    public function bulkDestroy(Request $request)
    {
        $user = $request->user() ?? Auth::user();
        $isSuperAdmin = $user ? (($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1) : false;
        if (!$isSuperAdmin && !$this->permissionService->hasPermission($user, 'form_entries.delete')) {
            abort(403, 'Form kayıtlarını toplu silme yetkiniz bulunmamaktadır.');
        }

        $request->validate([
            'entry_ids' => 'required|array|min:1',
            'entry_ids.*' => 'required|integer|exists:form_entries,id'
        ]);

        $entryIds = $request->input('entry_ids');
        $entries = FormEntryM::with(['template', 'user'])->whereIn('id', $entryIds)->get();

        if ($entries->isEmpty()) {
            return back()->with('warning', 'Silinecek geçerli form kaydı bulunamadı.');
        }

        $deletedCount = 0;
        $affectedTargetTemplates = [];

        DB::transaction(function () use ($entries, &$deletedCount, &$affectedTargetTemplates) {
            $kpiS = app(\App\Services\KpiTargetS::class);

            foreach ($entries as $formEntry) {
                $template = $formEntry->template;
                $wasApproved = $formEntry->status === 'approved';
                $entryYear = intval($formEntry->entry_date ? $formEntry->entry_date->format('Y') : now()->year);
                $templateId = $formEntry->form_template_id;
                $formEntryId = $formEntry->id;
                $tName = $template?->name ?? 'Dinamik Form';
                $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
                $oName = $formEntry->user?->name ?? 'Kullanıcı';

                $this->activityLogService->log(
                    'form_entry.bulk_delete',
                    "Toplu silme kapsamında form verisi silindi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Kayıt ID: #{$formEntryId})",
                    $formEntry
                );

                $formEntry->delete();
                $deletedCount++;

                if ($wasApproved && $templateId) {
                    $affectedTargetTemplates[$templateId . '_' . $entryYear] = [
                        'template_id' => $templateId,
                        'year' => $entryYear
                    ];
                }
            }

            // Etkilenen hedeflerin gerçekleşmelerini yeniden hesapla
            foreach ($affectedTargetTemplates as $item) {
                $targets = \App\Models\KpiTargetM::where('form_template_id', $item['template_id'])
                    ->where('target_year', $item['year'])
                    ->where('status', 'active')
                    ->get();
                foreach ($targets as $target) {
                    $kpiS->calculateTargetRealization($target);
                }
            }
        });

        return redirect()->route('form-entries.index')->with('success', "Seçilen {$deletedCount} adet form kaydı ve bağlı verileri başarıyla silindi.");
    }

    public function export(Request $request, FormEntryM $formEntry)
    {
        $user = Auth::user();
        $isOwner = ($formEntry->user_id === $user->id);
        $isSuperAdmin = ($user->role && $user->role->slug === 'sistem_yoneticisi') || $this->permissionService->hasPermission($user, 'roles.manage') || $user->id === 1;

        // Form sahibi, Sistem Yöneticisi veya exports.manage yetkisine sahip kullanıcılar Excel çıktısı alabilir
        if (!$isOwner && !$isSuperAdmin && !$this->permissionService->hasPermission($user, 'exports.manage')) {
            abort(403, 'Bu Excel çıktısını alma yetkiniz (exports.manage) bulunmamaktadır.');
        }

        $formEntry->loadMissing(['template', 'user']);
        $tName = $formEntry->template?->name ?? 'Dinamik Form';
        $eDate = $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '-';
        $oName = $formEntry->user?->name ?? 'Kullanıcı';

        $this->activityLogService->log(
            'form_entry.export',
            "Form verisi Excel olarak indirildi. Form: [{$tName}] (Giriş Tarihi: {$eDate}, Sahibi: {$oName}, Form ID: #{$formEntry->id})",
            $formEntry
        );

        $filters = $request->input('filters', []);

        return $this->formExportService->exportToExcel($formEntry, $filters);
    }

    public function downloadEmptyTemplate(Request $request, FormTemplateM $formTemplate)
    {
        $partitionValue = $request->query('partition_value');
        return $this->formExportService->exportEmptyTemplate($formTemplate, $partitionValue, $request->user());
    }

    public function importExcel(Request $request, FormTemplateM $formTemplate)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls'
        ]);

        try {
            $partitionValue = $request->input('partition_value');
            $formTemplate->loadMissing('fields.masterDataType');
            $fields = $formTemplate->fields;
            $partitionField = $formTemplate->partition_field_id ? $fields->firstWhere('id', $formTemplate->partition_field_id) : null;

            $file = $request->file('excel_file');
            $spreadsheet = IOFactory::load($file->getPathname());
            $sheet = $spreadsheet->getActiveSheet();

            $templateId = $formTemplate->id;
            $templatePath = storage_path("app/templates/template_{$templateId}.xlsx");

            // Eğer özel tasarım varsa, 6. satırdan başlar; yoksa 2. satırdan
            $headerRow = file_exists($templatePath) ? 5 : 1;
            $startRow = file_exists($templatePath) ? 6 : 2;
            $highestRow = $sheet->getHighestDataRow();

            $userScope = $this->getUserScope($request->user());
            $allowedNames = array_values(array_filter(array_map('trim', $userScope['allowed_user_names'] ?? [])));
            $singleAllowedUserName = (!$userScope['is_admin'] && count($allowedNames) === 1) ? $allowedNames[0] : null;

            // Bağlı (cascading) master_data alanları için öğeleri tek sorguda önden yükle (N+1 önlemi)
            $masterTypeIds = $fields->where('type', 'master_data')->pluck('master_data_type_id')->filter()->unique();
            $parentTypeIds = $fields->where('type', 'master_data')->map(fn($f) => $f->masterDataType?->parent_id)->filter()->unique();
            $allNeededTypeIds = $masterTypeIds->merge($parentTypeIds)->unique()->values();
            $itemsByType = $allNeededTypeIds->isNotEmpty()
                ? MasterDataItemM::whereIn('type_id', $allNeededTypeIds)
                    ->get(['id', 'type_id', 'parent_id', 'name'])
                    ->groupBy('type_id')
                : collect();

            $cascadingChildSpecs = [];
            foreach ($fields as $cf) {
                if ($cf->type === 'master_data' && !empty($cf->master_data_type_id) && !empty($cf->masterDataType?->parent_id)) {
                    $parentF = $fields->first(
                        fn($pf) => $pf->type === 'master_data' && (int) $pf->master_data_type_id === (int) $cf->masterDataType->parent_id
                    );
                    if ($parentF) {
                        $cascadingChildSpecs[] = [
                            'field' => $cf,
                            'parentField' => $parentF,
                            'parentTypeId' => (int) $cf->masterDataType->parent_id,
                            'childTypeId' => (int) $cf->master_data_type_id,
                        ];
                    }
                }
            }

            // İlk sütun Sıra No mu yoksa doğrudan ilk form alanı mı kontrol et (Geriye dönük uyumluluk)
            $firstFieldLabel = $fields->first() ? mb_strtolower(trim((string) $fields->first()->label), 'UTF-8') : '';
            $firstHeaderVal = mb_strtolower(trim((string) $sheet->getCell('A' . $headerRow)->getValue()), 'UTF-8');
            $hasRowNumberCol = ($firstHeaderVal !== $firstFieldLabel)
                && in_array($firstHeaderVal, ['sıra no', 'sira no', 'row no', '#'], true);
            $startColIndex = $hasRowNumberCol ? 2 : 1;

            $rowsData = [];
            $cascadingMismatches = [];
            $autoReplacedSalesCount = 0;

            $matchMasterItemName = function ($collection, string $rawVal): ?\App\Models\MasterDataItemM {
                $trimmed = trim($rawVal);
                if ($trimmed === '') {
                    return null;
                }
                $lower = mb_strtolower($trimmed, 'UTF-8');
                $dotVariant = str_contains($trimmed, ',') ? mb_strtolower(str_replace(',', '.', $trimmed), 'UTF-8') : null;
                $commaVariant = str_contains($trimmed, '.') ? mb_strtolower(str_replace('.', ',', $trimmed), 'UTF-8') : null;

                return $collection->first(function ($item) use ($lower, $dotVariant, $commaVariant) {
                    $itemLower = mb_strtolower(trim((string) $item->name), 'UTF-8');
                    return $itemLower === $lower
                        || ($dotVariant !== null && $itemLower === $dotVariant)
                        || ($commaVariant !== null && $itemLower === $commaVariant);
                });
            };

            for ($row = $startRow; $row <= $highestRow; $row++) {
                // Eğer A sütununda 'TOPLAM:' veya 'Form Adı:' yazıyorsa okumayı bitir (metadata bölümü)
                $firstColVal = (string) $sheet->getCell('A' . $row)->getValue();
                if (str_starts_with($firstColVal, 'TOPLAM:') || str_starts_with($firstColVal, 'Form Adı:')) {
                    break;
                }

                $rowData = [];
                $colIndex = $startColIndex;
                $isEmptyRow = true;
                $rowReplacedSales = false;

                foreach ($fields as $field) {
                    // Pasif / Girişe Kapalı alana Excel'den veri yükleme (es geç)
                    // 1. Şablondan doğrudan pasif yapılmış alan (is_disabled)
                    // 2. Parçalama değerine göre veya koşullu alana göre pasif yapılmış alan
                    $condVal = (!empty($partitionValue) && $partitionField && $field->condition_field_id == $partitionField->id)
                        ? $partitionValue
                        : ($rowData[$field->condition_field_id] ?? null);

                    $isFieldPassive = !empty($field->is_disabled)
                        || (!empty($condVal) && $this->formExportService->isFieldPassiveForValue($field, $condVal));

                    if ($isFieldPassive) {
                        $rowData[$field->id] = '';
                        $colIndex++;
                        continue;
                    }

                    $cellValue = $sheet->getCell([$colIndex, $row])->getFormattedValue();

                    // Hesaplama alanı veya formül olabilir diye hesaplanmış değere bakalım
                    try {
                        $rawValue = $sheet->getCell([$colIndex, $row])->getCalculatedValue();
                    } catch (\Throwable $e) {
                        $rawValue = $sheet->getCell([$colIndex, $row])->getValue();
                    }
                    if ($rawValue instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                        $rawValue = $rawValue->getPlainText();
                    }

                    $val = (string) $rawValue;

                    // Sayısal alanlarda veya sayısal değerlerde IEEE 754 float taşmalarını ve hassasiyet bozulmalarını temizle
                    // Örn: 622641.5094339623 -> 622641.51, 336734.69387755106 -> 336734.69, 219648.00000000003 -> 219648, 16.500000000000004 -> 16.5
                    if ($field->type === 'number' || is_numeric($rawValue)) {
                        if (is_numeric($rawValue)) {
                            $num = (float) $rawValue;
                            if (abs($num - round($num)) < 0.00001) {
                                $val = (string) round($num);
                            } else {
                                $val = (string) round($num, 2);
                            }
                        } elseif (is_string($rawValue)) {
                            $trimmed = trim($rawValue);
                            // Türkçe format (örn. 336.734,69 veya 622.641,51)
                            if (preg_match('/^-?\d{1,3}(\.\d{3})*,\d+$/', $trimmed)) {
                                $num = (float) str_replace(['.', ','], ['', '.'], $trimmed);
                                $val = (string) round($num, 2);
                            }
                        }
                    }

                    // Master data veya select alanında Excel formatlı metni varsa (örn. '1,30') koru
                    if (in_array($field->type, ['master_data', 'select']) && !empty($cellValue) && is_string($cellValue)) {
                        $trimmedCell = trim($cellValue);
                        if ($trimmedCell !== '' && $trimmedCell !== '-') {
                            $val = $trimmedCell;
                        }
                    }

                    $isAutoSelfUserField = (!empty($field->filter_by_user_group) && $singleAllowedUserName !== null);
                    if ($isAutoSelfUserField) {
                        $origVal = trim($val);
                        if ($origVal !== '' && mb_strtolower($origVal, 'UTF-8') !== mb_strtolower($singleAllowedUserName, 'UTF-8')) {
                            $rowReplacedSales = true;
                        }
                        $val = $singleAllowedUserName;
                    }

                    $isLockedPartitionField = ($partitionField && !empty($partitionValue) && $field->id == $partitionField->id);
                    if (trim($val) !== '' && !$isLockedPartitionField && !$isAutoSelfUserField) {
                        $isEmptyRow = false;
                    }

                    $rowData[$field->id] = trim($val);
                    $colIndex++;
                }

                // Eğer satır tamamen boşsa ekleme
                if (!$isEmptyRow) {
                    // Bağlı (cascading) master_data alanlarını üst değerle (örn. ÜLKE -> ŞEHİR) eşleştir; eşleşmiyorsa boş bırak
                    foreach ($cascadingChildSpecs as $spec) {
                        $cf = $spec['field'];
                        $pf = $spec['parentField'];
                        $rawChild = trim((string) ($rowData[$cf->id] ?? ''));
                        if ($rawChild === '') {
                            continue;
                        }

                        $rawParent = trim((string) ($rowData[$pf->id] ?? ''));
                        if ($rawParent === '' && $partitionField && (int) $pf->id === (int) $partitionField->id && !empty($partitionValue)) {
                            $rawParent = trim((string) $partitionValue);
                        }

                        if ($rawParent === '') {
                            $rowData[$cf->id] = '';
                            $cascadingMismatches[] = [
                                'rowNum' => count($rowsData) + 1,
                                'fieldId' => $cf->id,
                                'fieldLabel' => $cf->label ?: 'Master Data',
                                'pastedVal' => $rawChild,
                                'type' => 'master_data',
                                'reason' => "Önce [{$pf->label}] seçilmeli",
                            ];
                            continue;
                        }

                        $parentItem = $matchMasterItemName($itemsByType->get($spec['parentTypeId'], collect()), $rawParent);
                        if (!$parentItem) {
                            $rowData[$cf->id] = '';
                            $cascadingMismatches[] = [
                                'rowNum' => count($rowsData) + 1,
                                'fieldId' => $cf->id,
                                'fieldLabel' => $cf->label ?: 'Master Data',
                                'pastedVal' => $rawChild,
                                'type' => 'master_data',
                                'reason' => "[{$pf->label}] değeri ({$rawParent}) eşleşmedi",
                            ];
                            continue;
                        }

                        $childPool = $itemsByType->get($spec['childTypeId'], collect())->where('parent_id', $parentItem->id);
                        $matchedChild = $matchMasterItemName($childPool, $rawChild);
                        if ($matchedChild) {
                            $rowData[$cf->id] = $matchedChild->name;
                        } else {
                            $rowData[$cf->id] = '';
                            $cascadingMismatches[] = [
                                'rowNum' => count($rowsData) + 1,
                                'fieldId' => $cf->id,
                                'fieldLabel' => $cf->label ?: 'Master Data',
                                'pastedVal' => $rawChild,
                                'type' => 'master_data',
                                'reason' => "[{$parentItem->name}] ile eşleşmiyor",
                            ];
                        }
                    }

                    if ($rowReplacedSales) {
                        $autoReplacedSalesCount++;
                    }
                    $rowsData[] = [
                        'id' => uniqid(),
                        'values' => $rowData
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'rows' => $rowsData,
                'cascading_mismatches' => $cascadingMismatches,
                'auto_replaced_sales_count' => $autoReplacedSalesCount,
                'auto_replaced_sales_name' => $singleAllowedUserName,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Excel okunurken bir hata oluştu: ' . $e->getMessage()
            ], 500);
        }
    }

    public function getUserScope(\App\Models\UserM $user): array
    {
        // 1. Sistem Yöneticisi veya form_entries.view_all yetkisine sahipse tam yetkili
        if ($user->role?->slug === 'sistem_yoneticisi' || $this->permissionService->hasPermission($user, 'form_entries.view_all')) {
            return [
                'is_admin' => true,
                'is_manager' => true,
                'allowed_user_ids' => [],
                'allowed_user_names' => [],
            ];
        }

        // 2. Grup Yöneticisi mi? (managedGroups var veya form_entries.view_group yetkisi var)
        $managedGroupIds = $user->managedGroups()->pluck('groups.id')->toArray();
        if (empty($managedGroupIds) && $user->group_id && ($user->role?->slug === 'veri_giris_yoneticisi' || $this->permissionService->hasPermission($user, 'form_entries.view_group'))) {
            $managedGroupIds = [$user->group_id];
        }

        if (!empty($managedGroupIds) || $this->permissionService->hasPermission($user, 'form_entries.view_group')) {
            $groupUsers = \App\Models\UserM::whereIn('group_id', $managedGroupIds)->get();
            $userIds = $groupUsers->pluck('id')->push($user->id)->unique()->values()->toArray();
            $userNames = $groupUsers->pluck('name')->push($user->name)->unique()->values()->toArray();

            return [
                'is_admin' => false,
                'is_manager' => true,
                'allowed_user_ids' => $userIds,
                'allowed_user_names' => $userNames,
            ];
        }

        // 3. Normal Veri Girişi kullanıcısı: Sadece kendi adı ve ID'si
        return [
            'is_admin' => false,
            'is_manager' => false,
            'allowed_user_ids' => [$user->id],
            'allowed_user_names' => [$user->name],
        ];
    }

    /**
     * Kullanıcının form şablonuna özel sabitlenmiş (pinned) sütun tercihlerini veritabanına kaydeder.
     */
    public function savePinnedColumns(Request $request)
    {
        $request->validate([
            'template_id' => 'required|integer',
            'pinned_columns' => 'nullable|array',
            'pinned_column_ids' => 'nullable|array',
        ]);

        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Oturum açılmamış.'], 401);
        }

        $preferences = $user->preferences ?? [];
        if (!isset($preferences['pinned_columns']) || !is_array($preferences['pinned_columns'])) {
            $preferences['pinned_columns'] = [];
        }

        if ($request->has('pinned_columns')) {
            $raw = $request->pinned_columns;
            $preferences['pinned_columns'][(string) $request->template_id] = [
                'left' => array_map('intval', array_values($raw['left'] ?? [])),
                'right' => array_map('intval', array_values($raw['right'] ?? [])),
            ];
        } elseif ($request->has('pinned_column_ids')) {
            $preferences['pinned_columns'][(string) $request->template_id] = [
                'left' => array_map('intval', array_values($request->pinned_column_ids)),
                'right' => [],
            ];
        }

        $user->preferences = $preferences;
        $user->save();

        return response()->json([
            'success' => true,
            'template_id' => $request->template_id,
            'pinned_columns' => $preferences['pinned_columns'][(string) $request->template_id],
        ]);
    }

    /**
     * Form bildirimleri için şablon değişkenlerini hazırlar (parçalı form bilgisi dahil).
     */
    protected function getFormNotificationVariables(FormEntryM $formEntry): array
    {
        $formEntry->loadMissing(['template', 'user', 'partitionField']);
        $templateName = $formEntry->template?->name ?? 'Dinamik Form';
        $isPartitioned = !empty($formEntry->partition_value);
        $partitionFieldLabel = $formEntry->partitionField?->label ?? 'Kriter';
        $partitionValue = $formEntry->partition_value;

        if ($isPartitioned) {
            $formDisplayName = "{$templateName} [{$partitionFieldLabel}: {$partitionValue}]";
            $parcaBilgisi = " ({$partitionFieldLabel}: {$partitionValue} parçası)";
            $gonderimMetni = "parçalı formu gönderdi ({$partitionFieldLabel}: {$partitionValue})";
        } else {
            $formDisplayName = $templateName;
            $parcaBilgisi = "";
            $gonderimMetni = "formu gönderdi";
        }

        return [
            'user_name' => $formEntry->user?->name ?? 'Kullanıcı',
            'kullanici_adi' => $formEntry->user?->name ?? 'Kullanıcı',
            'form_name' => $formDisplayName,
            'form_adi' => $formDisplayName,
            'sablon_adi' => $templateName,
            'parca_bilgisi' => $parcaBilgisi,
            'gonderim_metni' => $gonderimMetni,
            'partition_value' => $partitionValue ?? '',
            'partition_field' => $partitionFieldLabel,
            'is_partitioned' => $isPartitioned ? '1' : '0',
            'entry_date' => $formEntry->entry_date ? $formEntry->entry_date->format('d.m.Y') : '',
        ];
    }

    /**
     * Form kayıt/güncelleme sırasında oluşan iş kuralı hatalarını 500 yerine kullanıcı uyarısına dönüştürür.
     */
    private function handleSaveException(Request $request, \Exception $e, string $context)
    {
        Log::warning("FormEntryC::{$context} kayıt uyarısı", [
            'user_id' => $request->user()?->id,
            'message' => $e->getMessage(),
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return back()->withInput()->with('error', $e->getMessage());
    }

    /**
     * Form onayı veya düzenleme talebi için onay beklenen yetkili kullanıcı isimlerini çözer.
     *
     * @return string[]
     */
    public function resolvePendingApproverNames(FormEntryM $formEntry, bool $forRevision, bool $viewerIsSuperAdmin): array
    {
        $ownerGroupId = $formEntry->user?->group_id;

        $candidates = \App\Models\UserM::where('is_active', true)
            ->with(['role.permissions', 'permissions', 'managedGroups'])
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'role_id', 'group_id']);

        $groupApprovers = [];
        $globalApprovers = [];
        $superAdmins = [];

        $checkPermission = function (\App\Models\UserM $candidate, string $slug): bool {
            if ($candidate->role && $candidate->role->slug === 'sistem_yoneticisi') {
                return true;
            }
            $override = $candidate->permissions->firstWhere('slug', $slug);
            if ($override) {
                return (bool) $override->pivot->allowed;
            }
            return $candidate->role ? $candidate->role->permissions->contains('slug', $slug) : false;
        };

        foreach ($candidates as $candidate) {
            if ((int) $candidate->id === (int) $formEntry->user_id) {
                continue;
            }

            $candidateIsSuperAdmin = ($candidate->role && $candidate->role->slug === 'sistem_yoneticisi')
                || $checkPermission($candidate, 'roles.manage')
                || (int) $candidate->id === 1;

            if ($candidateIsSuperAdmin) {
                $superAdmins[$candidate->id] = $candidate->name;
                continue;
            }

            $isGroupMgr = $ownerGroupId && $candidate->managedGroups->contains('id', $ownerGroupId);
            $hasGlobalView = $checkPermission($candidate, 'form_entries.view_all');
            $hasGlobalApprove = $checkPermission($candidate, 'form_entries.approve');
            $hasTrueGlobalApprove = $hasGlobalView && $hasGlobalApprove;

            if ($forRevision) {
                $hasManageRev = $checkPermission($candidate, 'form_entries.manage_revision_requests');
                if ($hasManageRev && $isGroupMgr) {
                    $groupApprovers[$candidate->id] = $candidate->name;
                } elseif ($hasManageRev && $hasTrueGlobalApprove) {
                    $globalApprovers[$candidate->id] = $candidate->name;
                }
            } else {
                $hasGroupApprove = $checkPermission($candidate, 'form_entries.approve_group');
                if ($isGroupMgr && ($hasGroupApprove || $hasGlobalApprove)) {
                    $groupApprovers[$candidate->id] = $candidate->name;
                } elseif ($hasTrueGlobalApprove) {
                    $globalApprovers[$candidate->id] = $candidate->name;
                }
            }
        }

        $resolved = $groupApprovers + $globalApprovers;
        if (!empty($resolved)) {
            return array_values($resolved);
        }

        if ($viewerIsSuperAdmin && !empty($superAdmins)) {
            return array_values($superAdmins);
        }

        return ['Yönetim'];
    }

    /**
     * Verilen başlangıç zamanından bu yana geçen bekleme süresini Türkçe metne çevirir.
     */
    public function formatWaitingDuration(?\Carbon\CarbonInterface $since): ?string
    {
        if ($since === null) {
            return null;
        }

        $totalMinutes = max(0, (int) $since->diffInMinutes(now()));

        if ($totalMinutes < 1) {
            return 'Az önce (1 dakikadan az)';
        }

        if ($totalMinutes < 60) {
            return "{$totalMinutes} dakikadır bekliyor";
        }

        if ($totalMinutes < 1440) {
            $hours = intdiv($totalMinutes, 60);
            $mins = $totalMinutes % 60;
            return $mins > 0
                ? "{$hours} saat {$mins} dakikadır bekliyor"
                : "{$hours} saattir bekliyor";
        }

        $days = intdiv($totalMinutes, 1440);
        $remHours = intdiv($totalMinutes % 1440, 60);

        return $remHours > 0
            ? "{$days} gün {$remHours} saattir bekliyor"
            : "{$days} gündür bekliyor";
    }

    /**
     * Gönderim tarihi ile onaylanma tarihi arasındaki onay süresini Türkçe metne çevirir.
     */
    public function formatApprovalElapsedDuration(?\Carbon\CarbonInterface $start, ?\Carbon\CarbonInterface $end): ?string
    {
        if ($start === null || $end === null) {
            return null;
        }

        $totalMinutes = $end->lt($start) ? 0 : (int) $start->diffInMinutes($end);

        if ($totalMinutes < 1) {
            return '1 dakikadan kısa sürede onaylandı';
        }

        if ($totalMinutes < 60) {
            return "{$totalMinutes} dakikada onaylandı";
        }

        if ($totalMinutes < 1440) {
            $hours = intdiv($totalMinutes, 60);
            $mins = $totalMinutes % 60;
            return $mins > 0
                ? "{$hours} saat {$mins} dakikada onaylandı"
                : "{$hours} saatte onaylandı";
        }

        $days = intdiv($totalMinutes, 1440);
        $remHours = intdiv($totalMinutes % 1440, 60);

        return $remHours > 0
            ? "{$days} gün {$remHours} saatte onaylandı"
            : "{$days} günde onaylandı";
    }
}
