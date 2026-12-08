<template>
  <CContainer fluid class="xg-page xg-report">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print xg-sticky xg-report-bar">
      <CNav variant="tabs" class="mb-0 flex-nowrap overflow-auto">
        <CNavItem v-for="tab in tabs" :key="tab.id">
          <CNavLink :active="activeTab === tab.id" @click="activeTab = tab.id" style="cursor:pointer; white-space:nowrap;">
            {{ tab.label }}
          </CNavLink>
        </CNavItem>
      </CNav>

      <div class="d-flex align-items-center gap-2 flex-wrap ms-auto">
        <!-- Collections Filters -->
        <template v-if="activeTab === 'collections'">
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('reports.startDate') }}:</span>
            <CFormInput type="date" v-model="colFilters.date_from" size="sm" @change="loadCollections" style="width:140px" />
          </div>
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('reports.endDate') }}:</span>
            <CFormInput type="date" v-model="colFilters.date_to" size="sm" @change="loadCollections" style="width:140px" />
          </div>
          <CButton size="sm" color="primary" @click="loadCollections">{{ t('reports.view') }}</CButton>
        </template>

        <!-- VS Filters -->
        <template v-if="activeTab === 'vs'">
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('common.year') }}:</span>
            <CFormInput type="number" v-model.number="vsYear" size="sm" :min="2020" :max="2035" @change="loadVsData" style="width:90px" />
          </div>
          <CButton size="sm" color="primary" @click="loadVsData" :disabled="loadingVs">
            <CSpinner v-if="loadingVs" size="sm" class="me-1" />{{ t('reports.view') }}
          </CButton>
        </template>

        <!-- Income Statement Filters -->
        <template v-if="activeTab === 'income'">
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('reports.startDate') }}:</span>
            <CFormInput type="date" v-model="incomeFilters.from" size="sm" @change="loadIncomeStatement" style="width:140px" />
          </div>
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('reports.endDate') }}:</span>
            <CFormInput type="date" v-model="incomeFilters.to" size="sm" @change="loadIncomeStatement" style="width:140px" />
          </div>
          <CButton size="sm" color="primary" @click="loadIncomeStatement" :disabled="loadingIncome">
            <CSpinner v-if="loadingIncome" size="sm" class="me-1" />{{ t('reports.view') }}
          </CButton>
        </template>

        <!-- Balance Sheet Filters -->
        <template v-if="activeTab === 'balance'">
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('reports.finStatement.asOf') }}:</span>
            <CFormInput type="date" v-model="balanceAsOf" size="sm" @change="loadBalanceSheet" style="width:140px" />
          </div>
          <CButton size="sm" color="primary" @click="loadBalanceSheet" :disabled="loadingBalance">
            <CSpinner v-if="loadingBalance" size="sm" class="me-1" />{{ t('reports.view') }}
          </CButton>
        </template>

        <!-- Cash Flow Filters -->
        <template v-if="activeTab === 'cashflow'">
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('reports.startDate') }}:</span>
            <CFormInput type="date" v-model="cashflowFilters.from" size="sm" @change="loadCashFlow" style="width:140px" />
          </div>
          <div class="d-flex align-items-center gap-1">
            <span class="small fw-semibold text-muted text-nowrap">{{ t('reports.endDate') }}:</span>
            <CFormInput type="date" v-model="cashflowFilters.to" size="sm" @change="loadCashFlow" style="width:140px" />
          </div>
          <CButton size="sm" color="primary" @click="loadCashFlow" :disabled="loadingCashflow">
            <CSpinner v-if="loadingCashflow" size="sm" class="me-1" />{{ t('reports.view') }}
          </CButton>
        </template>

        <!-- Export Excel Button -->
        <CButton color="success" size="sm" variant="outline" :disabled="isExportingExcel" @click="exportExcel">
          <CSpinner v-if="isExportingExcel" size="sm" class="me-1" />
          <CIcon v-else icon="cilCloudDownload" class="me-1" />
          {{ t('reports.exportExcel') }}
        </CButton>

        <!-- Export PDF Button -->
        <CButton color="danger" size="sm" variant="outline" :disabled="isExportingPdf" @click="exportPdf">
          <CSpinner v-if="isExportingPdf" size="sm" class="me-1" />
          <CIcon v-else icon="cilDescription" class="me-1" />
          {{ t('reports.export') }}
        </CButton>

        <!-- Print Button -->
        <CButton color="secondary" size="sm" variant="outline" @click="printReport">
          <CIcon icon="cilPrint" class="me-1" /> {{ t('reports.print') }}
        </CButton>
      </div>
    </div>

    <div class="border border-top-0 rounded-bottom p-2 p-md-3" id="print-area">

      <!-- Tab: Makusanyo (Collections) -->
      <div v-if="activeTab === 'collections'">

        <div v-if="loadingCol" class="text-center py-4"><CSpinner color="primary" /></div>
        <div v-else>
          <CRow class="g-2 mb-3 no-print">
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #198754 !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-success">{{ colStats.total_payments || 0 }} | {{ formatTZS(colStats.total_collected) }}</div>
                  <div class="text-muted small">{{ t('reports.totalCollected') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #dc3545 !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-danger">{{ colStats.debt_invoice_count || 0 }} | {{ formatTZS(colStats.total_outstanding) }}</div>
                  <div class="text-muted small">{{ t('reports.totalDebt') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6">{{ colStats.paid_count || 0 }} | {{ formatTZS(colStats.paid_amount) }}</div>
                  <div class="text-muted small">{{ t('reports.fullyPaid') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #ffc107 !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-warning">{{ colStats.partial_count || 0 }} | {{ formatTZS(colStats.partial_paid_amount) }}</div>
                  <div class="text-muted small">{{ t('reports.partialPaid') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
          </CRow>

          <!-- Discounts & Sponsorships breakdown -->
          <div class="no-print mb-3" v-if="byDiscountType.length || bySponsorshipType.length">
            <div class="fw-semibold text-muted small mb-1">{{ t('reports.discountsByType') }}</div>
            <CRow class="g-2 mb-2">
              <CCol xs="6" md="3" v-for="d in byDiscountType" :key="'disc-'+d.type">
                <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #6366f1 !important">
                  <CCardBody class="p-2">
                    <div class="fw-bold fs-6" style="color:#6366f1">{{ d.count || 0 }} | {{ formatTZS(d.amount_cents) }}</div>
                    <div class="text-muted small">{{ discountTypeLabel(d.type) }}</div>
                  </CCardBody>
                </CCard>
              </CCol>
            </CRow>

            <div class="fw-semibold text-muted small mb-1">{{ t('reports.sponsorshipsByType') }}</div>
            <CRow class="g-2">
              <CCol xs="6" md="4" v-for="s in bySponsorshipType" :key="'spon-'+s.type">
                <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #0ea5e9 !important">
                  <CCardBody class="p-2">
                    <div class="fw-bold fs-6" style="color:#0ea5e9">
                      {{ s.count || 0 }}<span v-if="s.type !== 'full'"> | {{ formatTZS(s.amount_cents) }}</span>
                    </div>
                    <div class="text-muted small">{{ sponsorshipTypeLabel(s.type) }}</div>
                  </CCardBody>
                </CCard>
              </CCol>
            </CRow>
          </div>

          <!-- Daily summary: one row per day. The debtor names used to live in
               this table too, which forced either a dropdown or a rowspan
               spanning 100+ rows; they now have their own table below. -->
          <CTable responsive hover class="mb-0" style="font-size:.85rem;">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell>{{ t('common.date') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.collectionsCol') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.totalDebt') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.totalPartialPaid') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-md-table-cell">{{ t('reports.paymentCount') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-end">{{ t('reports.debtorsCountColumn') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="row in pagedColRows" :key="row.date">
                <CTableDataCell>{{ row.date }}</CTableDataCell>
                <CTableDataCell class="fw-semibold text-success">{{ formatTZS(row.amount_cents) }}</CTableDataCell>
                <CTableDataCell class="fw-semibold text-danger">{{ formatTZS(row.total_debt_cents) }}</CTableDataCell>
                <CTableDataCell class="fw-semibold text-warning">{{ formatTZS(row.total_partial_paid_cents) }}</CTableDataCell>
                <CTableDataCell class="d-none d-md-table-cell">{{ row.count }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ debtorCountFor(row) }}</CTableDataCell>
              </CTableRow>
              <CTableRow v-if="!colRows.length">
                <CTableDataCell colspan="6" class="text-center text-muted py-4">{{ t('reports.noData') }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>

          <!-- Pagination -->
          <div v-if="colRows.length > colPageSize" class="d-flex align-items-center justify-content-between gap-2 mt-2 no-print">
            <div class="small text-muted">
              {{ t('reports.paginationInfo', { from: colPageFrom, to: colPageTo, total: colRows.length }) }}
            </div>
            <div class="d-flex gap-1">
              <CButton size="sm" color="secondary" variant="outline" :disabled="colPage === 1" @click="colPage--">
                {{ t('common.previous', 'Previous') }}
              </CButton>
              <CButton size="sm" color="secondary" variant="outline" :disabled="colPage === colTotalPages" @click="colPage++">
                {{ t('common.next', 'Next') }}
              </CButton>
            </div>
          </div>

          <!-- Debtor list. Its own table because it is a different granularity
               from the summary above: one line per student per day, paginated
               by debtor rather than by date, so a 108-debtor day no longer
               dictates the length of the page. -->
          <div class="mt-4">
            <div class="d-flex align-items-center justify-content-between mb-2 gap-2 flex-wrap">
              <h6 class="fw-bold mb-0">{{ t('reports.debtorsSectionTitle') }}</h6>
              <div class="d-flex align-items-center gap-3">
                <span class="small text-muted">
                  {{ t('reports.debtorsTotalOwed') }}: <strong class="text-danger">{{ formatTZS(debtorTotalOwed) }}</strong>
                </span>
                <!-- The total stays a range total: it sums every debtor in the
                     date range, not just the page, so changing this does not
                     change the figure beside it. -->
                <div class="d-flex align-items-center gap-2 no-print">
                  <CFormSelect v-model.number="debtorPageSize" size="sm" style="width:90px;">
                    <option v-for="n in debtorPageSizes" :key="n" :value="n">{{ n }}</option>
                  </CFormSelect>
                  <span class="small text-muted text-nowrap">{{ t('common.perPage') }}</span>
                </div>
              </div>
            </div>

            <CTable responsive hover class="mb-0" style="font-size:.85rem;">
              <CTableHead class="table-light">
                <CTableRow>
                  <CTableHeaderCell>{{ t('reports.studentNameColumn') }}</CTableHeaderCell>
                  <CTableHeaderCell>{{ t('reports.debtTermsColumn') }}</CTableHeaderCell>
                  <CTableHeaderCell class="text-end">{{ t('reports.amountOwed') }}</CTableHeaderCell>
                </CTableRow>
              </CTableHead>
              <CTableBody>
                <template v-for="g in groupedPagedDebtors" :key="g.date">
                  <CTableRow class="table-light">
                    <CTableDataCell colspan="2" class="fw-bold text-nowrap">
                      📅 {{ g.date }}
                      <span class="text-muted fw-normal ms-1">
                        ({{ t('reports.debtorsCountColumn') }}: {{ g.rows.length }})
                      </span>
                    </CTableDataCell>
                    <CTableDataCell class="text-end fw-bold text-danger">
                      {{ formatTZS(g.total_cents) }}
                    </CTableDataCell>
                  </CTableRow>
                  <CTableRow v-for="(d, i) in g.rows" :key="g.date + '-' + d.student_name + '-' + i">
                    <CTableDataCell class="ps-4">{{ d.student_name || '—' }}</CTableDataCell>
                    <CTableDataCell class="text-danger">{{ d.terms || '—' }}</CTableDataCell>
                    <CTableDataCell class="text-end fw-semibold text-danger">
                      {{ formatTZS(d.balance_cents) }}
                    </CTableDataCell>
                  </CTableRow>
                </template>
                <CTableRow v-if="!debtorRows.length">
                  <CTableDataCell colspan="3" class="text-center text-muted py-4">
                    {{ t('reports.noDebtors') }}
                  </CTableDataCell>
                </CTableRow>
              </CTableBody>
            </CTable>

            <div v-if="debtorRows.length > debtorPageSize"
                 class="d-flex align-items-center justify-content-between gap-2 mt-2 no-print">
              <div class="small text-muted">
                {{ t('reports.paginationInfo', { from: debtorPageFrom, to: debtorPageTo, total: debtorRows.length }) }}
              </div>
              <div class="d-flex gap-1">
                <CButton size="sm" color="secondary" variant="outline"
                         :disabled="debtorPage === 1" @click="debtorPage--">
                  {{ t('common.previous', 'Previous') }}
                </CButton>
                <CButton size="sm" color="secondary" variant="outline"
                         :disabled="debtorPage === debtorTotalPages" @click="debtorPage++">
                  {{ t('common.next', 'Next') }}
                </CButton>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Tab: Madeni (Debtors aging) -->
      <div v-if="activeTab === 'debtors'">
        <div v-if="loadingDebt" class="text-center py-4"><CSpinner color="primary" /></div>
        <div v-else>
          <CRow class="g-2 mb-3 no-print">
            <CCol xs="6" sm="3" v-for="bucket in debtBuckets" :key="bucket.label">
              <CCard class="text-center border-0 shadow-sm h-100" :style="`border-left:3px solid ${bucket.color} !important`">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6" :style="`color:${bucket.color}`">{{ formatTZS(bucket.total) }}</div>
                  <div class="text-muted small">{{ bucket.label }}</div>
                  <div class="text-muted" style="font-size:.72rem;">{{ bucket.count }} {{ t('reports.invoicesShort') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
          </CRow>

          <CTable responsive hover class="mb-0" style="font-size:.85rem;">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell>{{ t('reports.student') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-md-table-cell">{{ t('common.class') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-lg-table-cell">{{ t('reports.guardian') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-lg-table-cell">{{ t('reports.village') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('invoices.balance') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-md-table-cell">{{ t('reports.termsNotPaid') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.daysOverdue') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.agingStatus') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="d in debtors" :key="d.id">
                <CTableDataCell>
                  <div class="fw-semibold">{{ d.full_name }}</div>
                  <div class="text-muted small">{{ d.admission_number }}</div>
                </CTableDataCell>
                <CTableDataCell class="d-none d-md-table-cell small">{{ d.school_class }}</CTableDataCell>
                <CTableDataCell class="d-none d-lg-table-cell small">
                  <div>{{ d.guardian_name }}</div>
                  <div class="text-muted">{{ d.guardian_phone }}</div>
                </CTableDataCell>
                <CTableDataCell class="d-none d-lg-table-cell small">{{ d.village_street }}</CTableDataCell>
                <CTableDataCell class="fw-bold text-danger">{{ formatTZS(d.outstanding_cents) }}</CTableDataCell>
                <CTableDataCell class="d-none d-md-table-cell small">{{ d.terms_not_paid }}</CTableDataCell>
                <CTableDataCell class="small">{{ d.oldest_age || 0 }}</CTableDataCell>
                <CTableDataCell>
                  <CBadge :color="agingColor(d.oldest_age)" shape="rounded-pill">{{ agingLabel(d.oldest_age) }}</CBadge>
                </CTableDataCell>
              </CTableRow>
              <CTableRow v-if="!debtors.length">
                <CTableDataCell colspan="8" class="text-center text-muted py-4">{{ t('reports.noData') }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </div>
      </div>

      <!-- Tab: Darasa (By Class) -->
      <div v-if="activeTab === 'byclass'">
        <div v-if="loadingClass" class="text-center py-4"><CSpinner color="primary" /></div>
        <div v-else>
          <CRow class="g-2 mb-3 no-print">
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #0d6efd !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-primary">{{ classData.length }}</div>
                  <div class="text-muted small">{{ t('reports.classReport.classCount') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #6c757d !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-secondary">{{ formatTZS(classStats.totalBilled) }}</div>
                  <div class="text-muted small">{{ t('reports.classReport.totalBilled') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #198754 !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-success">{{ formatTZS(classStats.totalCollected) }}</div>
                  <div class="text-muted small">{{ t('reports.classReport.totalCollected') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="6" md="3">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #dc3545 !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-danger">{{ formatTZS(classStats.totalDebt) }}</div>
                  <div class="text-muted small">{{ t('reports.classReport.totalDebt') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
          </CRow>

          <CTable responsive hover class="mb-0" style="font-size:.85rem;">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell>{{ t('reports.classReport.class') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.classReport.students') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.classReport.invoiced') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.classReport.collected') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-md-table-cell">{{ t('reports.classReport.debt') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-lg-table-cell text-center">{{ t('reports.classReport.paidInv') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-lg-table-cell text-center">{{ t('reports.classReport.partialInv') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-lg-table-cell text-center">{{ t('reports.classReport.unpaidInv') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-md-table-cell">{{ t('reports.classReport.pct') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="c in classData" :key="c.class_name">
                <CTableDataCell class="fw-semibold">{{ c.class_name }}</CTableDataCell>
                <CTableDataCell>{{ c.student_count }}</CTableDataCell>
                <CTableDataCell>{{ formatTZS(c.total_billed_cents) }}</CTableDataCell>
                <CTableDataCell class="text-success">{{ formatTZS(c.total_collected_cents) }}</CTableDataCell>
                <CTableDataCell class="d-none d-md-table-cell text-danger">{{ formatTZS(c.total_outstanding_cents) }}</CTableDataCell>
                <CTableDataCell class="d-none d-lg-table-cell text-center text-success">{{ c.paid_count || 0 }}</CTableDataCell>
                <CTableDataCell class="d-none d-lg-table-cell text-center text-warning">{{ c.partial_count || 0 }}</CTableDataCell>
                <CTableDataCell class="d-none d-lg-table-cell text-center text-danger">{{ c.unpaid_count || 0 }}</CTableDataCell>
                <CTableDataCell class="d-none d-md-table-cell">
                  <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="height:6px;">
                      <div class="progress-bar bg-success" :style="`width:${collectionPct(c)}%`"></div>
                    </div>
                    <span class="small">{{ collectionPct(c) }}%</span>
                  </div>
                </CTableDataCell>
              </CTableRow>
              <CTableRow v-if="!classData.length">
                <CTableDataCell colspan="9" class="text-center text-muted py-4">{{ t('reports.noData') }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </div>
      </div>

      <!-- Tab: Gharama vs Makusanyo -->
      <div v-if="activeTab === 'vs'">
        <div v-if="loadingVs" class="text-center py-4"><CSpinner color="primary" /></div>
        <div v-else>
          <CRow class="g-2 mb-3 no-print">
            <CCol xs="6" md="4">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #198754 !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-success">{{ formatTZS(vsStats.totalCollections) }}</div>
                  <div class="text-muted small">{{ t('reports.vsReport.totalCollections') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="6" md="4">
              <CCard class="text-center border-0 shadow-sm h-100" style="border-left:3px solid #dc3545 !important">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6 text-danger">{{ formatTZS(vsStats.totalExpenses) }}</div>
                  <div class="text-muted small">{{ t('reports.vsReport.totalExpenses') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
            <CCol xs="12" md="4">
              <CCard class="text-center border-0 shadow-sm h-100" :style="`border-left:3px solid ${vsStats.surplus >= 0 ? '#198754' : '#dc3545'} !important`">
                <CCardBody class="p-2">
                  <div class="fw-bold fs-6" :class="vsStats.surplus >= 0 ? 'text-success' : 'text-danger'">
                    {{ formatTZS(vsStats.surplus) }}
                  </div>
                  <div class="text-muted small">{{ t('reports.vsReport.surplusDeficit') }}</div>
                </CCardBody>
              </CCard>
            </CCol>
          </CRow>
          <CTable responsive hover class="mb-0" style="font-size:.85rem;">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell>{{ t('reports.month') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.collections') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('reports.vsReport.expenses') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-md-table-cell">{{ t('reports.vsReport.surplus') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="r in vsData" :key="r.month">
                <CTableDataCell>{{ monthName(r.month) }}</CTableDataCell>
                <CTableDataCell class="text-success">{{ formatTZS(r.collections_cents) }}</CTableDataCell>
                <CTableDataCell class="text-danger">{{ formatTZS(r.expenses_cents) }}</CTableDataCell>
                <CTableDataCell class="d-none d-md-table-cell fw-semibold"
                  :class="(r.collections_cents - r.expenses_cents) >= 0 ? 'text-success' : 'text-danger'">
                  {{ formatTZS(r.collections_cents - r.expenses_cents) }}
                </CTableDataCell>
              </CTableRow>
              <CTableRow v-if="!vsData.length">
                <CTableDataCell colspan="4" class="text-center text-muted py-4">{{ t('reports.noData') }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </div>
      </div>

      <!-- Tab: Income Statement -->
      <div v-if="activeTab === 'income'">
        <div v-if="loadingIncome" class="text-center py-4"><CSpinner color="primary" /></div>
        <div v-else-if="incomeData" style="max-width:640px;">
          <h6 class="fw-bold text-success mb-2">{{ t('reports.finStatement.revenue') }}</h6>
          <CTable bordered class="mb-3" style="font-size:.85rem;">
            <CTableBody>
              <CTableRow>
                <CTableDataCell>{{ t('reports.finStatement.feeCollections') }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(incomeData.revenue?.fee_collections) }}</CTableDataCell>
              </CTableRow>
              <CTableRow class="table-light fw-semibold">
                <CTableDataCell>{{ t('reports.finStatement.totalRevenue') }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(incomeData.revenue?.total) }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>

          <h6 class="fw-bold text-danger mb-2">{{ t('reports.finStatement.expenses') }}</h6>
          <CTable bordered class="mb-3" style="font-size:.85rem;">
            <CTableBody>
              <CTableRow v-for="cat in incomeData.expenses?.by_category || []" :key="cat.category">
                <CTableDataCell>{{ cat.category }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(cat.amount_cents) }}</CTableDataCell>
              </CTableRow>
              <CTableRow>
                <CTableDataCell>{{ t('reports.finStatement.payroll') }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(incomeData.expenses?.payroll) }}</CTableDataCell>
              </CTableRow>
              <CTableRow class="table-light fw-semibold">
                <CTableDataCell>{{ t('reports.finStatement.totalExpenses') }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(incomeData.expenses?.total) }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>

          <CCard class="border-0 shadow-sm" :style="`border-left:4px solid ${incomeData.net_income_cents >= 0 ? '#198754' : '#dc3545'} !important`">
            <CCardBody class="d-flex justify-content-between align-items-center">
              <span class="fw-bold">{{ incomeData.net_income_cents >= 0 ? t('reports.finStatement.netIncome') : t('reports.finStatement.netLoss') }}</span>
              <span class="fw-bold fs-5" :class="incomeData.net_income_cents >= 0 ? 'text-success' : 'text-danger'">
                {{ formatTZS(Math.abs(incomeData.net_income_cents || 0)) }}
              </span>
            </CCardBody>
          </CCard>
        </div>
        <div v-else class="text-center text-muted py-4">{{ t('reports.noData') }}</div>
      </div>

      <!-- Tab: Balance Sheet -->
      <div v-if="activeTab === 'balance'">
        <div v-if="loadingBalance" class="text-center py-4"><CSpinner color="primary" /></div>
        <div v-else-if="balanceData">
          <CRow class="g-3">
            <CCol md="6">
              <h6 class="fw-bold mb-2" style="color:#4c1d95;">{{ t('reports.finStatement.assets') }}</h6>
              <CTable bordered class="mb-2" style="font-size:.85rem;">
                <CTableBody>
                  <CTableRow>
                    <CTableDataCell>{{ t('reports.finStatement.cashAndBank') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.assets?.cash_and_bank?.amount_cents) }}</CTableDataCell>
                  </CTableRow>
                  <CTableRow>
                    <CTableDataCell>{{ t('reports.finStatement.receivables') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.assets?.receivables?.amount_cents) }}</CTableDataCell>
                  </CTableRow>
                  <CTableRow>
                    <CTableDataCell>{{ t('reports.finStatement.fixedAssets') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.assets?.fixed_assets?.amount_cents) }}</CTableDataCell>
                  </CTableRow>
                  <CTableRow class="table-light fw-semibold">
                    <CTableDataCell>{{ t('reports.finStatement.totalAssets') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.assets?.total) }}</CTableDataCell>
                  </CTableRow>
                </CTableBody>
              </CTable>
            </CCol>
            <CCol md="6">
              <h6 class="fw-bold mb-2" style="color:#b45309;">{{ t('reports.finStatement.liabilities') }}</h6>
              <CTable bordered class="mb-2" style="font-size:.85rem;">
                <CTableBody>
                  <CTableRow>
                    <CTableDataCell>{{ t('reports.finStatement.payables') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.liabilities?.payables?.amount_cents) }}</CTableDataCell>
                  </CTableRow>
                  <CTableRow class="table-light fw-semibold">
                    <CTableDataCell>{{ t('reports.finStatement.totalLiabilities') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.liabilities?.total) }}</CTableDataCell>
                  </CTableRow>
                </CTableBody>
              </CTable>

              <h6 class="fw-bold mb-2" style="color:#065f46;">{{ t('reports.finStatement.equity') }}</h6>
              <CTable bordered class="mb-0" style="font-size:.85rem;">
                <CTableBody>
                  <CTableRow>
                    <CTableDataCell>{{ t('reports.finStatement.retainedEarnings') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.equity?.retained) }}</CTableDataCell>
                  </CTableRow>
                  <CTableRow class="table-light fw-semibold">
                    <CTableDataCell>{{ t('reports.finStatement.totalEquity') }}</CTableDataCell>
                    <CTableDataCell class="text-end">{{ formatTZS(balanceData.equity?.total) }}</CTableDataCell>
                  </CTableRow>
                </CTableBody>
              </CTable>
            </CCol>
          </CRow>
        </div>
        <div v-else class="text-center text-muted py-4">{{ t('reports.noData') }}</div>
      </div>

      <!-- Tab: Cash Flow -->
      <div v-if="activeTab === 'cashflow'">
        <div v-if="loadingCashflow" class="text-center py-4"><CSpinner color="primary" /></div>
        <div v-else-if="cashflowData" style="max-width:640px;">
          <h6 class="fw-bold mb-2" style="color:#075985;">{{ t('reports.finStatement.operatingActivities') }}</h6>
          <CTable bordered class="mb-3" style="font-size:.85rem;">
            <CTableBody>
              <CTableRow>
                <CTableDataCell>{{ t('reports.finStatement.feeCollections') }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(cashflowData.operating?.fee_collections) }}</CTableDataCell>
              </CTableRow>
              <CTableRow>
                <CTableDataCell>{{ t('reports.finStatement.expensePayments') }}</CTableDataCell>
                <CTableDataCell class="text-end text-danger">({{ formatTZS(cashflowData.operating?.expense_payments) }})</CTableDataCell>
              </CTableRow>
              <CTableRow>
                <CTableDataCell>{{ t('reports.finStatement.payrollPayments') }}</CTableDataCell>
                <CTableDataCell class="text-end text-danger">({{ formatTZS(cashflowData.operating?.payroll_payments) }})</CTableDataCell>
              </CTableRow>
              <CTableRow>
                <CTableDataCell>{{ t('reports.finStatement.supplierPayments') }}</CTableDataCell>
                <CTableDataCell class="text-end text-danger">({{ formatTZS(cashflowData.operating?.supplier_payments) }})</CTableDataCell>
              </CTableRow>
              <CTableRow class="table-light fw-semibold">
                <CTableDataCell>{{ t('reports.finStatement.netOperating') }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(cashflowData.operating?.net) }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>

          <h6 class="fw-bold mb-2" style="color:#075985;">{{ t('reports.finStatement.investingActivities') }}</h6>
          <CTable bordered class="mb-3" style="font-size:.85rem;">
            <CTableBody>
              <CTableRow>
                <CTableDataCell>{{ t('reports.finStatement.assetPurchases') }}</CTableDataCell>
                <CTableDataCell class="text-end text-danger">({{ formatTZS(cashflowData.investing?.asset_purchases) }})</CTableDataCell>
              </CTableRow>
              <CTableRow class="table-light fw-semibold">
                <CTableDataCell>{{ t('reports.finStatement.netInvesting') }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ formatTZS(cashflowData.investing?.net) }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>

          <CCard class="border-0 shadow-sm" :style="`border-left:4px solid ${cashflowData.net_change_cents >= 0 ? '#198754' : '#dc3545'} !important`">
            <CCardBody class="d-flex justify-content-between align-items-center">
              <span class="fw-bold">{{ t('reports.finStatement.netChange') }}</span>
              <span class="fw-bold fs-5" :class="cashflowData.net_change_cents >= 0 ? 'text-success' : 'text-danger'">
                {{ formatTZS(cashflowData.net_change_cents) }}
              </span>
            </CCardBody>
          </CCard>
        </div>
        <div v-else class="text-center text-muted py-4">{{ t('reports.noData') }}</div>
      </div>

    </div>

    <PrintSheet v-model="printing" :title="printData.title" :lines="printData.lines" :columns="printData.columns" :rows="printData.rows" :footer="printData.footer" :landscape="printData.landscape" :sections="printData.sections" />
  </CContainer>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSchoolStore } from '@/stores/school'
import { useBrandingStore } from '@/stores/branding'
import api from '@/services/api'
import { dateLocale } from '@/utils/dates'
import PrintSheet from '@/components/PrintSheet.vue'

const { t } = useI18n()
const schoolStore = useSchoolStore()
const branding = useBrandingStore()

const activeTab = ref('collections')
const tabs = computed(() => [
  { id: 'collections', label: t('reports.collections') },
  { id: 'debtors', label: t('reports.debtors') },
  { id: 'byclass', label: t('reports.byClass') },
  { id: 'vs', label: t('reports.vsTitle') },
  { id: 'income', label: t('reports.incomeStatement') },
  { id: 'balance', label: t('reports.balanceSheet') },
  { id: 'cashflow', label: t('reports.cashFlowTitle') },
])

// Collections
const loadingCol = ref(false)
const colRows = ref([])
const colStats = ref({})
const colPage = ref(1)
const colPageSize = 10
const colTotalPages = computed(() => Math.max(1, Math.ceil(colRows.value.length / colPageSize)))
const pagedColRows = computed(() => {
  const start = (colPage.value - 1) * colPageSize
  return colRows.value.slice(start, start + colPageSize)
})
const colPageFrom = computed(() => colRows.value.length ? (colPage.value - 1) * colPageSize + 1 : 0)
const colPageTo = computed(() => Math.min(colPage.value * colPageSize, colRows.value.length))
watch(colPage, (p) => { if (p < 1) colPage.value = 1; if (p > colTotalPages.value) colPage.value = colTotalPages.value })

// Each day renders one table line per debtor. A day with no debtors still needs
// a single line, otherwise its collections/partial-paid figures would have no
// row to sit in and the day would vanish from the report entirely.
const rowDebtorLines = (row) => {
  const detailed = row.debtors_detailed || []
  if (detailed.length) return detailed

  // Older cached responses only carried the joined "NAME (TERMS)" strings.
  // Split them back apart rather than dropping the names.
  const legacy = (row.debtors || []).map((d) => {
    const m = /^(.*?)\s*\(([^)]*)\)\s*$/.exec(d)
    return m
      ? { student_name: m[1], terms: m[2], balance_cents: 0 }
      : { student_name: d, terms: '', balance_cents: 0 }
  })
  return legacy.length ? legacy : [{ student_name: '', terms: '', balance_cents: 0 }]
}
// ── Debtor list ───────────────────────────────────────────────────────────
// Flattened across every day in range so it paginates by debtor. Paginating by
// date meant one page could be 10 days x 108 debtors; the count of rows on
// screen now matches the count the pager reports.
// rowDebtorLines() pads a day that has no debtors with one blank entry, so its
// raw length would report "1" for a day with none. Count only real names, which
// is exactly what the debtor table lists.
const debtorCountFor = (row) => rowDebtorLines(row).filter((d) => d.student_name).length

const debtorRows = computed(() =>
  colRows.value.flatMap((row) =>
    rowDebtorLines(row)
      .filter((d) => d.student_name)
      .map((d) => ({ ...d, date: row.date })),
  ),
)

const debtorTotalOwed = computed(() =>
  debtorRows.value.reduce((sum, d) => sum + (d.balance_cents || 0), 0),
)

const debtorPage = ref(1)
const debtorPageSizes = [20, 50, 100, 200, 500]
const debtorPageSize = ref(20)
const debtorTotalPages = computed(() =>
  Math.max(1, Math.ceil(debtorRows.value.length / debtorPageSize.value)),
)
const pagedDebtorRows = computed(() => {
  const start = (debtorPage.value - 1) * debtorPageSize.value
  return debtorRows.value.slice(start, start + debtorPageSize.value)
})
// Groups the current page's rows under their collection date, matching the
// "Collections (TZS)" table above. debtorRows is already ordered by date
// (it flattens colRows, which is itself date-ordered), so consecutive rows
// sharing a date collapse into one group — a date split across a page
// boundary simply continues as its own group on the next page, which is the
// same trade-off the flat pagination above already accepts.
const groupedPagedDebtors = computed(() => {
  const groups = []
  for (const d of pagedDebtorRows.value) {
    const last = groups[groups.length - 1]
    if (last && last.date === d.date) {
      last.rows.push(d)
      last.total_cents += d.balance_cents || 0
    } else {
      groups.push({ date: d.date, rows: [d], total_cents: d.balance_cents || 0 })
    }
  }
  return groups
})
const debtorPageFrom = computed(() =>
  debtorRows.value.length ? (debtorPage.value - 1) * debtorPageSize.value + 1 : 0,
)
const debtorPageTo = computed(() =>
  Math.min(debtorPage.value * debtorPageSize.value, debtorRows.value.length),
)

// A shorter result set must not strand the reader on a page that no longer
// exists — otherwise changing the date range shows an empty table.
watch(debtorTotalPages, (pages) => {
  if (debtorPage.value > pages) debtorPage.value = pages
})

// Changing the page size renumbers every page, so staying on page 5 would land
// on unrelated rows. Start again from the top.
watch(debtorPageSize, () => {
  debtorPage.value = 1
})

const byDiscountType = ref([])
const bySponsorshipType = ref([])
const discountTypeLabel = (type) => t(`reports.discountTypes.${type}`, type)
const sponsorshipTypeLabel = (type) => t(`reports.sponsorshipTypes.${type}`, type)
const colFilters = ref({
  date_from: new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10),
  date_to: new Date().toISOString().slice(0, 10),
})

// Debtors
const loadingDebt = ref(false)
const debtors = ref([])
const debtBuckets = computed(() => [
  { label: t('reports.agingBuckets.current'), color: '#198754', total: debtBucketTotals.value[0], count: debtBucketCounts.value[0] },
  { label: t('reports.agingBuckets.days31'),  color: '#ffc107', total: debtBucketTotals.value[1], count: debtBucketCounts.value[1] },
  { label: t('reports.agingBuckets.days61'),  color: '#fd7e14', total: debtBucketTotals.value[2], count: debtBucketCounts.value[2] },
  { label: t('reports.agingBuckets.over90'),  color: '#dc3545', total: debtBucketTotals.value[3], count: debtBucketCounts.value[3] },
])
const debtBucketTotals = ref([0, 0, 0, 0])
const debtBucketCounts = ref([0, 0, 0, 0])

// By class
const loadingClass = ref(false)
const classData = ref([])

const classStats = computed(() => {
  let totalBilled = 0
  let totalCollected = 0
  let totalDebt = 0
  classData.value.forEach(c => {
    totalBilled += c.total_billed_cents || 0
    totalCollected += c.total_collected_cents || 0
    totalDebt += c.total_outstanding_cents || 0
  })
  return { totalBilled, totalCollected, totalDebt }
})

// VS
const loadingVs = ref(false)
const vsData = ref([])
const vsYear = ref(new Date().getFullYear())

// Income Statement
const loadingIncome = ref(false)
const incomeData = ref(null)
const incomeFilters = ref({
  from: new Date(new Date().getFullYear(), 0, 1).toISOString().slice(0, 10),
  to: new Date().toISOString().slice(0, 10),
})

// Balance Sheet
const loadingBalance = ref(false)
const balanceData = ref(null)
const balanceAsOf = ref(new Date().toISOString().slice(0, 10))

// Cash Flow
const loadingCashflow = ref(false)
const cashflowData = ref(null)
const cashflowFilters = ref({
  from: new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10),
  to: new Date().toISOString().slice(0, 10),
})

const vsStats = computed(() => {
  let totalCollections = 0
  let totalExpenses = 0
  vsData.value.forEach(r => {
    totalCollections += r.collections_cents || 0
    totalExpenses += r.expenses_cents || 0
  })
  return {
    totalCollections,
    totalExpenses,
    surplus: totalCollections - totalExpenses,
  }
})

function monthName(m) {
  const keys = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec']
  const key = keys[(m - 1) % 12]
  return key ? t(`common.months.${key}`) : String(m)
}

function formatTZS(cents) {
  return 'TZS ' + Math.round((cents || 0) / 100).toLocaleString('sw-TZ', { maximumFractionDigits: 0 })
}
function collectionPct(c) {
  if (!c.total_billed_cents) return 0
  // An overpaid class (collected > billed) would otherwise show e.g. "40000%" —
  // this is a % of fee collected, capped at 100 like any completion metric.
  return Math.min(100, Math.round((c.total_collected_cents / c.total_billed_cents) * 100))
}
function agingLabel(days) {
  if (!days || days <= 30) return '0-30'
  if (days <= 60) return '31-60'
  if (days <= 90) return '61-90'
  return '90+'
}
function agingColor(days) {
  if (!days || days <= 30) return 'success'
  if (days <= 60) return 'warning'
  if (days <= 90) return 'dark'
  return 'danger'
}

async function loadCollections() {
  loadingCol.value = true
  colPage.value = 1
  debtorPage.value = 1
  try {
    const { data } = await api.get('/reports/collections', {
      params: { from: colFilters.value.date_from, to: colFilters.value.date_to },
    })
    const d = data.data || data
    colRows.value = (d.rows || []).map(r => ({
      date: r.period,
      amount_cents: r.amount_cents,
      total_debt_cents: r.total_debt_cents,
      debtors: r.debtors || [],
      debtors_detailed: r.debtors_detailed || [],
      total_partial_paid_cents: r.total_partial_paid_cents,
      count: r.payment_count,
    }))
    colStats.value = {
      total_payments: d.summary?.total_payments || 0,
      total_collected: d.summary?.total_amount_cents || 0,
      total_outstanding: d.summary?.total_outstanding_cents || 0,
      debt_invoice_count: d.summary?.debt_invoice_count || 0,
      paid_count: d.summary?.paid_count || 0,
      paid_amount: d.summary?.paid_amount_cents || 0,
      partial_count: d.summary?.partial_count || 0,
      partial_paid_amount: d.summary?.partial_paid_amount_cents || 0,
    }
    byDiscountType.value = d.by_discount_type || []
    bySponsorshipType.value = d.by_sponsorship_type || []
  } catch {} finally { loadingCol.value = false }
}

async function loadDebtors() {
  loadingDebt.value = true
  try {
    const { data } = await api.get('/reports/debtor-aging')
    const buckets = data.buckets || {}
    // Backend has 5 buckets (current = not-yet-due, plus 4 aging ranges); the
    // UI only has 4 slots, so "current" folds into the 1-30 days slot.
    const slotOf = { current: 0, days_1_30: 0, days_31_60: 1, days_61_90: 2, over_90: 3 }
    const counts = [0, 0, 0, 0]
    const totals = [0, 0, 0, 0]
    const flat = []
    Object.entries(slotOf).forEach(([key, slot]) => {
      const b = buckets[key] || { count: 0, amount_cents: 0, students: [] }
      counts[slot] += b.count || 0
      totals[slot] += b.amount_cents || 0
      ;(b.students || []).forEach(s => flat.push({ ...s, bucket: key }))
    })
    // Most overdue first — otherwise every "current" (0 days) debtor lists
    // before any genuinely overdue one, and a table full of "0" up top reads
    // as if aging were broken even though the underlying numbers are correct.
    debtors.value = flat.sort((a, b) => (b.oldest_age || 0) - (a.oldest_age || 0))
    debtBucketCounts.value = counts
    debtBucketTotals.value = totals
  } catch {} finally { loadingDebt.value = false }
}

async function loadByClass() {
  loadingClass.value = true
  try {
    const { data } = await api.get('/reports/by-class')
    const d = data.data || data
    classData.value = d.rows || d || []
  } catch {} finally { loadingClass.value = false }
}

async function loadVsData() {
  loadingVs.value = true
  try {
    const { data } = await api.get('/reports/expenses-vs-collections', { params: { year: vsYear.value } })
    const d = data.data || data
    vsData.value = d.rows || d || []
  } catch {} finally { loadingVs.value = false }
}

async function loadIncomeStatement() {
  loadingIncome.value = true
  try {
    const { data } = await api.get('/reports/income-statement', {
      params: { from: incomeFilters.value.from, to: incomeFilters.value.to },
    })
    incomeData.value = data.data || data
  } catch {} finally { loadingIncome.value = false }
}

async function loadBalanceSheet() {
  loadingBalance.value = true
  try {
    const { data } = await api.get('/reports/balance-sheet', { params: { as_of: balanceAsOf.value } })
    balanceData.value = data.data || data
  } catch {} finally { loadingBalance.value = false }
}

async function loadCashFlow() {
  loadingCashflow.value = true
  try {
    const { data } = await api.get('/reports/cash-flow', {
      params: { from: cashflowFilters.value.from, to: cashflowFilters.value.to },
    })
    cashflowData.value = data.data || data
  } catch {} finally { loadingCashflow.value = false }
}

// ── Export current tab to Excel ────────────────────────────────────────────
const isExportingExcel = ref(false)
const reportTypeByTab = {
  collections: 'collections',
  debtors: 'debtor-aging',
  byclass: 'by-class',
  vs: 'vs',
  income: 'income-statement',
  balance: 'balance-sheet',
  cashflow: 'cash-flow',
}

function exportParams() {
  switch (activeTab.value) {
    case 'collections': return { from: colFilters.value.date_from, to: colFilters.value.date_to }
    case 'vs': return { year: vsYear.value }
    case 'income': return { from: incomeFilters.value.from, to: incomeFilters.value.to }
    case 'balance': return { as_of: balanceAsOf.value }
    case 'cashflow': return { from: cashflowFilters.value.from, to: cashflowFilters.value.to }
    default: return {}
  }
}

async function downloadReport(format, mime, isBusy) {
  const type = reportTypeByTab[activeTab.value]
  if (!type) return
  isBusy.value = true
  try {
    const response = await api.get(`/reports/${type}/${format}`, { params: exportParams(), responseType: 'blob' })
    const url = window.URL.createObjectURL(new Blob([response.data], { type: mime }))
    const link = document.createElement('a')
    link.href = url
    link.setAttribute('download', `${type}_${new Date().toISOString().slice(0, 10)}.${format}`)
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)
  } catch (e) {
    console.error(`${format} export error`, e)
  } finally {
    isBusy.value = false
  }
}

const isExportingPdf = ref(false)
const exportExcel = () => downloadReport('xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', isExportingExcel)
const exportPdf = () => downloadReport('pdf', 'application/pdf', isExportingPdf)

// ── Print: only the data of the open report (no cards, tabs or buttons), through the shared print sheet ──
const printing = ref(false)
const col = (label, value, align) => ({ label, value, align })
const money = (c) => formatTZS(c)
const period = (from, to) => `${t('reports.startDate')}: ${from} | ${t('reports.endDate')}: ${to}`
// A statement is a list of [label, amount] lines; a line with no amount is a section heading.
const statementColumns = () => [col(t('common.name'), (r) => r[0]), col(t('common.amount'), (r) => r[1], 'end')]

const printData = computed(() => {
  const title = tabs.value.find((x) => x.id === activeTab.value)?.label || t('reports.title')
  const base = { title, lines: [], columns: [], rows: [], footer: [], landscape: false, sections: [] }
  switch (activeTab.value) {
    case 'collections': {
      const st = colStats.value || {}
      return { ...base, landscape: true, lines: [period(colFilters.value.date_from, colFilters.value.date_to)],
        columns: [
          col(t('common.date'), (r) => r.date),
          col(t('reports.collectionsCol'), (r) => money(r.amount_cents), 'end'),
          col(t('reports.totalDebt'), (r) => money(r.total_debt_cents), 'end'),
          col(t('reports.totalPartialPaid'), (r) => money(r.total_partial_paid_cents), 'end'),
          col(t('reports.paymentCount'), (r) => r.count, 'end'),
          col(t('reports.debtorsCountColumn'), (r) => debtorCountFor(r), 'end'),
        ],
        rows: colRows.value,
        footer: colRows.value.length ? [[t('common.total'), money(st.total_collected), money(st.total_outstanding), money(st.partial_paid_amount), st.total_payments || 0, '']] : [],
        // the "Debtors (Terms Not Paid)" part of the report, as on screen
        sections: debtorRows.value.length ? [{
          title: t('reports.debtorsSectionTitle'),
          columns: [
            col(t('common.date'), (d) => d.date),
            col(t('reports.studentNameColumn'), (d) => d.student_name),
            col(t('reports.debtTermsColumn'), (d) => d.terms),
            col(t('reports.amountOwed'), (d) => money(d.balance_cents), 'end'),
          ],
          rows: debtorRows.value,
          footer: [[t('common.total'), '', '', money(debtorTotalOwed.value)]],
        }] : [] }
    }
    case 'debtors':
      return { ...base, landscape: true,
        columns: [
          col(t('reports.student'), (d) => [d.full_name, d.admission_number].filter(Boolean).join(' · ')),
          col(t('common.class'), (d) => d.school_class),
          col(t('reports.guardian'), (d) => [d.guardian_name, d.guardian_phone].filter(Boolean).join(' · ')),
          col(t('reports.village'), (d) => d.village_street),
          col(t('invoices.balance'), (d) => money(d.outstanding_cents), 'end'),
          col(t('reports.termsNotPaid'), (d) => d.terms_not_paid),
          col(t('reports.daysOverdue'), (d) => d.oldest_age || 0, 'end'),
          col(t('reports.agingStatus'), (d) => agingLabel(d.oldest_age)),
        ],
        rows: debtors.value }
    case 'byclass':
      return { ...base, landscape: true,
        columns: [
          col(t('reports.classReport.class'), (c) => c.class_name),
          col(t('reports.classReport.students'), (c) => c.student_count, 'end'),
          col(t('reports.classReport.invoiced'), (c) => money(c.total_billed_cents), 'end'),
          col(t('reports.classReport.collected'), (c) => money(c.total_collected_cents), 'end'),
          col(t('reports.classReport.debt'), (c) => money(c.total_outstanding_cents), 'end'),
          col(t('reports.classReport.paidInv'), (c) => c.paid_count || 0, 'end'),
          col(t('reports.classReport.partialInv'), (c) => c.partial_count || 0, 'end'),
          col(t('reports.classReport.unpaidInv'), (c) => c.unpaid_count || 0, 'end'),
          col(t('reports.classReport.pct'), (c) => `${collectionPct(c)}%`, 'end'),
        ],
        rows: classData.value }
    case 'vs':
      return { ...base, lines: [`${t('common.year')}: ${vsYear.value}`],
        columns: [
          col(t('reports.month'), (r) => monthName(r.month)),
          col(t('reports.collections'), (r) => money(r.collections_cents), 'end'),
          col(t('reports.vsReport.expenses'), (r) => money(r.expenses_cents), 'end'),
          col(t('reports.vsReport.surplus'), (r) => money(r.collections_cents - r.expenses_cents), 'end'),
        ],
        rows: vsData.value }
    case 'income': {
      const d = incomeData.value || {}
      const f = (k) => t(`reports.finStatement.${k}`)
      const rows = [[f('revenue'), ''], [f('feeCollections'), money(d.revenue?.fee_collections)], [f('totalRevenue'), money(d.revenue?.total)],
        [f('expenses'), ''], ...(d.expenses?.by_category || []).map((c) => [c.category, money(c.amount_cents)]),
        [f('payroll'), money(d.expenses?.payroll)], [f('totalExpenses'), money(d.expenses?.total)]]
      return { ...base, lines: [period(incomeFilters.value.from, incomeFilters.value.to)], columns: statementColumns(), rows: incomeData.value ? rows : [],
        footer: incomeData.value ? [[d.net_income_cents >= 0 ? f('netIncome') : f('netLoss'), money(d.net_income_cents)]] : [] }
    }
    case 'balance': {
      const d = balanceData.value || {}
      const f = (k) => t(`reports.finStatement.${k}`)
      const rows = [[f('assets'), ''], [f('cashAndBank'), money(d.assets?.cash_and_bank?.amount_cents)], [f('receivables'), money(d.assets?.receivables?.amount_cents)],
        [f('fixedAssets'), money(d.assets?.fixed_assets?.amount_cents)], [f('totalAssets'), money(d.assets?.total)],
        [f('liabilities'), ''], [f('payables'), money(d.liabilities?.payables?.amount_cents)], [f('totalLiabilities'), money(d.liabilities?.total)],
        [f('equity'), ''], [f('retainedEarnings'), money(d.equity?.retained)], [f('totalEquity'), money(d.equity?.total)]]
      return { ...base, lines: [`${f('asOf')}: ${balanceAsOf.value}`], columns: statementColumns(), rows: balanceData.value ? rows : [] }
    }
    case 'cashflow': {
      const d = cashflowData.value || {}
      const f = (k) => t(`reports.finStatement.${k}`)
      const out = (v) => `(${money(v)})`
      const rows = [[f('operatingActivities'), ''], [f('feeCollections'), money(d.operating?.fee_collections)], [f('expensePayments'), out(d.operating?.expense_payments)],
        [f('payrollPayments'), out(d.operating?.payroll_payments)], [f('supplierPayments'), out(d.operating?.supplier_payments)], [f('netOperating'), money(d.operating?.net)],
        [f('investingActivities'), ''], [f('assetPurchases'), out(d.investing?.asset_purchases)], [f('netInvesting'), money(d.investing?.net)]]
      return { ...base, lines: [period(cashflowFilters.value.from, cashflowFilters.value.to)], columns: statementColumns(), rows: cashflowData.value ? rows : [],
        footer: cashflowData.value ? [[f('netChange'), money(d.net_change_cents)]] : [] }
    }
  }
  return base
})

async function printReport() {
  // the report must be loaded before it can be printed
  if (activeTab.value === 'collections' && !colRows.value.length && !loadingCol.value) await loadCollections()
  printing.value = true
}

watch(activeTab, (tab) => {
  if (tab === 'debtors' && !debtors.value.length) loadDebtors()
  if (tab === 'byclass' && !classData.value.length) loadByClass()
  if (tab === 'vs' && !vsData.value.length) loadVsData()
  if (tab === 'income' && !incomeData.value) loadIncomeStatement()
  if (tab === 'balance' && !balanceData.value) loadBalanceSheet()
  if (tab === 'cashflow' && !cashflowData.value) loadCashFlow()
})

// Every report is scoped server-side by the active school (via X-School-Id) —
// switching schools while a tab is already populated must refresh it instead
// of silently keeping the previous school's numbers on screen.
watch(() => schoolStore.activeSchoolId, () => {
  if (activeTab.value === 'collections') loadCollections()
  else if (activeTab.value === 'debtors') loadDebtors()
  else if (activeTab.value === 'byclass') loadByClass()
  else if (activeTab.value === 'vs') loadVsData()
  else if (activeTab.value === 'income') loadIncomeStatement()
  else if (activeTab.value === 'balance') loadBalanceSheet()
  else if (activeTab.value === 'cashflow') loadCashFlow()
})

onMounted(async () => { try { await loadCollections() } catch {} })
</script>

<style>
/* Printing goes through components/PrintSheet.vue (data only); nothing page-specific is needed here. */
</style>
