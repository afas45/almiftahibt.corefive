<?php
function renderPagination($total_pages, $current_page, $base_url = '', $additional_params = [], $page_param = 'page') {
    if ($total_pages <= 1) return;
    
    // Build query string from additional params, preserving search and other filters
    $qs = '';
    if (!empty($additional_params)) {
        $qs = '&' . http_build_query($additional_params);
    }
    
    echo '<div class="flex items-center justify-between border-t border-gray-100 bg-white px-4 py-3 sm:px-6 rounded-b-2xl shadow-sm">';
    echo '<div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">';
    echo '<div><p class="text-sm text-gray-700">Menampilkan halaman <span class="font-medium">' . $current_page . '</span> dari <span class="font-medium">' . $total_pages . '</span></p></div>';
    echo '<div><nav class="isolate inline-flex -space-x-px rounded-md shadow-sm" aria-label="Pagination">';
    
    // Previous button
    if ($current_page > 1) {
        $prev = $current_page - 1;
        echo '<a href="?' . $page_param . '=' . $prev . $qs . '" class="relative inline-flex items-center rounded-l-md px-2 py-2 text-gray-400 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 focus:z-20 focus:outline-offset-0"><span class="sr-only">Previous</span><i class="ph ph-caret-left h-5 w-5"></i></a>';
    } else {
        echo '<span class="relative inline-flex items-center rounded-l-md px-2 py-2 text-gray-300 ring-1 ring-inset ring-gray-300 focus:z-20 focus:outline-offset-0 cursor-not-allowed"><i class="ph ph-caret-left h-5 w-5"></i></span>';
    }
    
    // Page numbers
    $start_page = max(1, $current_page - 2);
    $end_page = min($total_pages, $current_page + 2);
    
    if ($start_page > 1) {
        echo '<a href="?' . $page_param . '=1' . $qs . '" class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 focus:z-20 focus:outline-offset-0">1</a>';
        if ($start_page > 2) {
            echo '<span class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-inset ring-gray-300 focus:outline-offset-0">...</span>';
        }
    }
    
    for ($i = $start_page; $i <= $end_page; $i++) {
        if ($i == $current_page) {
            echo '<span aria-current="page" class="relative z-10 inline-flex items-center bg-tosca px-4 py-2 text-sm font-semibold text-white focus:z-20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-tosca">' . $i . '</span>';
        } else {
            echo '<a href="?' . $page_param . '=' . $i . $qs . '" class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 focus:z-20 focus:outline-offset-0">' . $i . '</a>';
        }
    }
    
    if ($end_page < $total_pages) {
        if ($end_page < $total_pages - 1) {
            echo '<span class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-inset ring-gray-300 focus:outline-offset-0">...</span>';
        }
        echo '<a href="?' . $page_param . '=' . $total_pages . $qs . '" class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 focus:z-20 focus:outline-offset-0">' . $total_pages . '</a>';
    }
    
    // Next button
    if ($current_page < $total_pages) {
        $next = $current_page + 1;
        echo '<a href="?' . $page_param . '=' . $next . $qs . '" class="relative inline-flex items-center rounded-r-md px-2 py-2 text-gray-400 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 focus:z-20 focus:outline-offset-0"><span class="sr-only">Next</span><i class="ph ph-caret-right h-5 w-5"></i></a>';
    } else {
        echo '<span class="relative inline-flex items-center rounded-r-md px-2 py-2 text-gray-300 ring-1 ring-inset ring-gray-300 focus:z-20 focus:outline-offset-0 cursor-not-allowed"><i class="ph ph-caret-right h-5 w-5"></i></span>';
    }
    
    echo '</nav></div></div></div>';
}
?>
