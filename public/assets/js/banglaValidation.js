document.addEventListener('DOMContentLoaded', function () {
    var banglaRegex = /^[\u0980-\u09FF\u09E6-\u09EF\u0964\u0965\s\-,.()\/:]+$/;

    document.querySelectorAll('input[name$="_bn"]').forEach(function (el) {
        el.classList.add('bangla');
    });

    // বাংলা ইনপুট ফিল্ডের ইভেন্ট ডেলিগেশন হ্যান্ডলার (ডাইনামিক ইনপুটসহ)
    document.addEventListener('input', function (event) {
        var el = event.target;
        if (!el || !el.matches || !el.matches('input[name$="_bn"]')) {
            return;
        }
        el.classList.add('bangla');

        var inputValue = el.value.trim();
        var errorElement = el.nextElementSibling;

        // আগের error message থাকলে রিসেট করবো
        if (!errorElement || !errorElement.classList.contains('error-bangla')) {
            var span = document.createElement('span');
            span.className = 'error-bangla text-danger';
            span.style.fontSize = '12px';
            el.parentNode.insertBefore(span, el.nextSibling);
            errorElement = span;
        }

        if (!banglaRegex.test(inputValue) && inputValue !== '') {
            errorElement.textContent = '⚠️ দয়া করে শুধুমাত্র বাংলায় লিখুন।';
            el.classList.add('has-error');
            el.style.borderColor = 'red';
        } else {
            errorElement.textContent = '';
            el.classList.remove('has-error');
            el.style.borderColor = '';
        }
    });
});
