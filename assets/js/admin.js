
document.addEventListener("DOMContentLoaded", function () {

    const todayDate = document.getElementById("todayDate");

    const today = new Date();

    if (todayDate) {
        todayDate.textContent = today.toLocaleDateString(
            "en-US",
            {
                weekday: "short",
                month: "short",
                day: "numeric",
                year: "numeric"
            }
        );
    }

    const calendar = document.getElementById("miniCalendar");

    if (calendar) {

        const year = today.getFullYear();
        const month = today.getMonth();

        const firstDay = new Date(year, month, 1).getDay();

        const daysInMonth = new Date(
            year,
            month + 1,
            0
        ).getDate();

        const monthName = today.toLocaleDateString(
            "en-US",
            {
                month: "long",
                year: "numeric"
            }
        );

        let html = `
            <div class="calendar-header">
                <span>${monthName}</span>
            </div>

            <div class="calendar-grid">
        `;

        const weekdays = [
            "Sun",
            "Mon",
            "Tue",
            "Wed",
            "Thu",
            "Fri",
            "Sat"
        ];

        weekdays.forEach(function (day) {
            html += `
                <div class="calendar-weekday">
                    ${day}
                </div>
            `;
        });

        // Empty cells before the first day
        for (let i = 0; i < firstDay; i++) {
            html += "<div></div>";
        }

        // Calendar dates
        for (let day = 1; day <= daysInMonth; day++) {

            const isToday = day === today.getDate();

            html += `
                <div class="calendar-day ${isToday ? "today" : ""}">
                    ${day}
                </div>
            `;
        }

        html += "</div>";

        calendar.innerHTML = html;
    }

});
