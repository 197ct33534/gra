{{-- Phiên hết hạn (mã 419, để máy lâu không dùng): Livewire hỏi bằng tiếng Anh, thay bằng câu tiếng Việt. --}}
<script>
    document.addEventListener('livewire:init', () => {
        let asked = false

        window.Livewire.interceptRequest(({ onError }) => {
            onError(({ response, preventDefault }) => {
                if (response?.status !== 419) {
                    return
                }

                preventDefault()

                if (asked) {
                    return
                }

                asked = true

                if (confirm('Phiên làm việc đã hết hạn vì để máy lâu không dùng. Nội dung chưa lưu phải nhập lại. Bấm OK để tải lại trang.')) {
                    window.location.reload()
                }
            })
        })
    })
</script>
