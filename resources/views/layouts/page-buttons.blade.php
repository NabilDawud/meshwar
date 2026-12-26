{{-- To the other pages of a long list. The page has pagination and changePage. --}}
<nav x-show="pagination.last_page > 1" x-cloak aria-label="صفحات القائمة" class="p-4 flex items-center justify-between gap-3">
    <button type="button" @click="changePage(pagination.current_page - 1)" :disabled="pagination.current_page <= 1" class="button-second">السابق</button>
    <span>صفحة <b x-text="pagination.current_page"></b> من <b x-text="pagination.last_page"></b></span>
    <button type="button" @click="changePage(pagination.current_page + 1)" :disabled="pagination.current_page >= pagination.last_page" class="button-second">التالي</button>
</nav>
