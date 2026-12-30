const CUSTOMER_EXCEL_THEME = {
    headerBg: '217346',
    headerFg: 'FFFFFF',
    altRow: 'F3F8F4',
    border: '90A4AE',
    emptyBg: 'FFF3CD',
    emptyFg: '856404'
};

function customerExcelBorder() {
    const side = { style: 'thin', color: { rgb: CUSTOMER_EXCEL_THEME.border } };
    return { top: side, bottom: side, left: side, right: side };
}

function customerExcelFont(overrides) {
    return Object.assign({
        name: 'Arial',
        sz: 11,
        color: { rgb: '212121' }
    }, overrides || {});
}

function customerExcelAlign(overrides) {
    return Object.assign({
        horizontal: 'right',
        vertical: 'center',
        wrapText: true,
        readingOrder: 2
    }, overrides || {});
}

function customerStyledCell(value, style, type) {
    const cellType = type || (typeof value === 'number' ? 'n' : 's');
    return {
        v: value == null ? '' : value,
        t: cellType,
        s: style
    };
}

function customerHeaderStyle() {
    return {
        font: customerExcelFont({ bold: true, color: { rgb: CUSTOMER_EXCEL_THEME.headerFg }, sz: 11 }),
        fill: { patternType: 'solid', fgColor: { rgb: CUSTOMER_EXCEL_THEME.headerBg } },
        alignment: customerExcelAlign({ horizontal: 'center' }),
        border: customerExcelBorder()
    };
}

function customerDataStyle(isAlt) {
    const style = {
        font: customerExcelFont(),
        alignment: customerExcelAlign(),
        border: customerExcelBorder()
    };
    if (isAlt) {
        style.fill = { patternType: 'solid', fgColor: { rgb: CUSTOMER_EXCEL_THEME.altRow } };
    }
    return style;
}

function customerEmptyStyle() {
    return {
        font: customerExcelFont({ italic: true, color: { rgb: CUSTOMER_EXCEL_THEME.emptyFg } }),
        fill: { patternType: 'solid', fgColor: { rgb: CUSTOMER_EXCEL_THEME.emptyBg } },
        alignment: customerExcelAlign({ horizontal: 'center' }),
        border: customerExcelBorder()
    };
}

function buildCustomerWorkbook(rows) {
    const wb = XLSX.utils.book_new();
    wb.Workbook = wb.Workbook || {};
    wb.Workbook.Views = [{ RTL: true }];

    const headers = [
        'ناوی کڕیار',
        'ژمارە مۆبایلی یەکەم',
        'ژمارە مۆبایلی دووەم',
        'کۆی قەرزی سەر کڕیار'
    ];
    const colCount = headers.length;
    const headerStyle = customerHeaderStyle();
    const aoa = [headers.map((header) => customerStyledCell(header, headerStyle, 's'))];

    if (!rows.length) {
        aoa.push([
            customerStyledCell('هیچ داتایەک نەدۆزرایەوە', customerEmptyStyle(), 's'),
            customerStyledCell('', customerEmptyStyle(), 's'),
            customerStyledCell('', customerEmptyStyle(), 's'),
            customerStyledCell('', customerEmptyStyle(), 's')
        ]);
    } else {
        rows.forEach((row, index) => {
            const style = customerDataStyle(index % 2 === 1);
            const textStyle = Object.assign({}, style, { numFmt: '@' });
            const amountStyle = Object.assign({}, style, { numFmt: '#,##0.00' });
            aoa.push([
                customerStyledCell(row.name || '', style, 's'),
                customerStyledCell(row.mobile1 || '', textStyle, 's'),
                customerStyledCell(row.mobile2 || '', textStyle, 's'),
                customerStyledCell(Number(row.total_debt || 0), amountStyle, 'n')
            ]);
        });
    }

    const ws = XLSX.utils.aoa_to_sheet(aoa);
    ws['!views'] = [{ rightToLeft: true, state: 'normal' }];
    ws['!cols'] = [
        { wch: 28 },
        { wch: 22 },
        { wch: 22 },
        { wch: 28 }
    ];
    ws['!rows'] = [{ hpt: 24 }].concat(new Array(Math.max(aoa.length - 1, 0)).fill({ hpt: 20 }));

    if (!rows.length) {
        ws['!merges'] = [{ s: { r: 1, c: 0 }, e: { r: 1, c: colCount - 1 } }];
    }

    XLSX.utils.book_append_sheet(wb, ws, 'کڕیارەکان');
    return wb;
}

function exportCustomersToExcel() {
    if (typeof XLSX === 'undefined') {
        if (typeof Swal !== 'undefined') {
            Swal.fire('هەڵە', 'کتێبخانەی Excel بارنەبووە. پەڕەکە refresh بکە.', 'error');
        } else {
            alert('کتێبخانەی Excel بارنەبووە');
        }
        return;
    }

    const $exportBtn = $('#exportCustomersExcelBtn');
    const originalHtml = $exportBtn.length ? $exportBtn.html() : '';

    if ($exportBtn.length) {
        $exportBtn.prop('disabled', true);
        $exportBtn.html('<i class="fas fa-spinner fa-spin me-1"></i>چاوەڕوان بە...');
    }

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'چاوەڕوان بە...',
            text: 'خەملێنراوە بۆ ئیکسپۆرتی Excel (.xlsx)',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });
    }

    fetch('../process/customer/export_excel.php')
        .then((response) => response.json().then((data) => ({ ok: response.ok, data })))
        .then(({ ok, data }) => {
            if (!ok || !data.success) {
                throw new Error((data && data.message) || 'هەڵەیەک لە ئیکسپۆرتکردن هەیە');
            }

            const wb = buildCustomerWorkbook(Array.isArray(data.data) ? data.data : []);
            const filename = `کڕیارەکان_${new Date().toISOString().split('T')[0]}.xlsx`;
            XLSX.writeFile(wb, filename);

            if (typeof Swal !== 'undefined') {
                Swal.fire('سەرکەوتوو', 'فایلی Excel (.xlsx) بە سەرکەوتوویی داگیرا', 'success');
            }
        })
        .catch((error) => {
            console.error('Customer Excel export failed:', error);
            if (typeof Swal !== 'undefined') {
                Swal.fire('هەڵە', error.message || 'هەڵەیەک لە ئیکسپۆرتکردن هەیە', 'error');
            } else {
                alert(error.message || 'هەڵەیەک لە ئیکسپۆرتکردن هەیە');
            }
        })
        .finally(() => {
            if ($exportBtn.length) {
                $exportBtn.prop('disabled', false);
                $exportBtn.html(originalHtml);
            }
        });
}

$(document).ready(function () {
    const $exportBtn = $('#exportCustomersExcelBtn');
    if (!$exportBtn.length) {
        return;
    }

    $exportBtn.on('click', function () {
        if ($exportBtn.prop('disabled')) {
            return;
        }
        exportCustomersToExcel();
    });
});

window.exportCustomersToExcel = exportCustomersToExcel;
