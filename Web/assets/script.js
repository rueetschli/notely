document.addEventListener('DOMContentLoaded', () => {
  const countdownItems = document.querySelectorAll('.timeline li[data-exam-date]');

  const updateCountdown = () => {
    const now = new Date();
    countdownItems.forEach((item) => {
      const target = item.dataset.examDate;
      const countdownElement = item.querySelector('[data-countdown]');
      if (!target || !countdownElement) {
        return;
      }

      const examDate = new Date(target);
      if (Number.isNaN(examDate.getTime())) {
        return;
      }

      const diffMs = examDate.getTime() - now.getTime();
      const diffDays = Math.ceil(diffMs / (1000 * 60 * 60 * 24));

      if (diffDays > 1) {
        countdownElement.textContent = `Noch ${diffDays} Tage`;
      } else if (diffDays === 1) {
        countdownElement.textContent = 'Noch 1 Tag';
      } else if (diffDays === 0) {
        countdownElement.textContent = 'Heute ist es soweit!';
      } else {
        countdownElement.textContent = 'Prüfung abgeschlossen';
      }
    });
  };

  updateCountdown();
  setInterval(updateCountdown, 60 * 1000);

  document.querySelectorAll('details.form-details').forEach((element) => {
    element.addEventListener('toggle', () => {
      if (element.open) {
        element.querySelector('input, textarea')?.focus();
      }
    });
  });
});
