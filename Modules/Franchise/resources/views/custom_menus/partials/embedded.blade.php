<div id="embedded_menus_search" class="d-none mb-5">
    <div class="d-flex align-items-center position-relative" style="max-width: 360px;">
        <i class="ki-outline ki-magnifier fs-3 position-absolute ms-5"></i>
        <input type="text" id="embedded_menu_search" class="form-control form-control-solid ps-13"
               placeholder="{{ app()->getLocale() == 'ar' ? 'بحث في القوائم...' : 'Search menus...' }}" />
    </div>
</div>
<div id="embedded_menus_container" class="row"></div>
<div id="embedded_menus_empty" class="text-center py-10 text-muted">
    {{ app()->getLocale() == 'ar' ? 'الرجاء اختيار ممنوح لعرض صلاحيات القوائم' : 'Select a franchisee to manage menu permissions' }}
</div>
<div class="modal fade" id="embedded_missing_products_modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="fw-bold">{{ app()->getLocale() == 'ar' ? 'المنتجات المرتبطة' : 'Linked Products' }}</h3>
                <div class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal">
                    <i class="ki-outline ki-cross fs-1"></i>
                </div>
            </div>
            <div class="modal-body">
                <div id="embedded_modal_status_area"></div>
                <ul id="embedded_missing_list" class="list-group list-group-flush fs-6 fw-bold text-gray-700"></ul>
            </div>
        </div>
    </div>
</div>
@dashboardcan(\Modules\Franchise\Support\FranchisePermissions::for('Menus', 'update'))
<button type="button" id="embedded_save_menus" class="btn btn-primary d-none mt-5">
    <span class="indicator-label"><i class="ki-outline ki-check-circle fs-2 me-2"></i>{{ __('franchise::lang.save') }}</span>
    <span class="indicator-progress">{{ __('franchise::lang.please_wait') }} <span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
</button>
@enddashboardcan
