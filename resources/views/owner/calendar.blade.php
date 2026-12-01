<!DOCTYPE html>

<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Reservation Calendar</title>

<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.css">

<link rel="stylesheet"
href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">

</head>

<body class="{{ !empty($isAdmin) ? 'admin-body' : 'owner-body' }} reservation-calendar-page">
@if(!empty($isAdmin))
    @include('partials.admin-notification-float')
@endif

<div class="back-btn">
    <button type="button" onclick="window.history.back(); return false;">Back</button>
</div>

<div class="calendar-container">

<header class="calendar-page-heading">
    <div>
        <span>{{ !empty($isAdmin) ? 'Administrator workspace' : 'Reservation workspace' }}</span>
        <h1>{{ !empty($isAdmin) ? 'All Reservations Calendar' : 'Reservation Calendar' }}</h1>
        <p>Colors identify spot, hotel, and restaurant reservations. The style shows reservation approval status; select a reservation to see payment status separately.</p>
    </div>
    <div class="calendar-filter">
        <select id="calendarPeriod" aria-label="Calendar period">
            <option value="today">Today</option>
            <option value="week">This week</option>
            <option value="month" selected>This month</option>
            <option value="list">Upcoming list</option>
        </select>
    </div>
</header>

@php
    $pendingStatuses = ['pending', 'pending_payment', 'pending_verification'];
    $calendarStatus = function ($status) use ($pendingStatuses) {
        if (in_array($status, $pendingStatuses, true)) return 'pending';
        return $status === 'approved' ? 'approved' : 'cancelled';
    };
    $calendarReservationStatus = fn ($status) => match ($status) {
        'approved' => 'Approved by owner',
        'pending_payment' => 'Awaiting traveller payment',
        'pending_verification' => 'Awaiting payment verification',
        'pending' => 'Awaiting owner approval',
        'cancelled' => 'Cancelled',
        'rejected' => 'Rejected',
        default => ucfirst(str_replace('_', ' ', (string) $status)),
    };
    $calendarPaymentStatus = function ($booking) {
        $method = $booking->payment_method;
        $methodName = \App\Support\PaymentChoice::label($method);

        if (\App\Support\PaymentChoice::paidOnline($booking)) {
            return $booking->status === 'approved'
                ? 'Paid online; reservation approved'
                : 'Paid online; awaiting owner approval';
        }

        if ($method === 'cash') {
            return $booking->status === 'approved'
                ? 'Cash selected; payment is handled at the place'
                : 'Cash selected; verify payment at the place before approval';
        }

        if ($booking->receipt) {
            return $booking->status === 'approved'
                ? $methodName.' receipt verified'
                : $methodName.' receipt submitted; awaiting owner verification';
        }

        if (\App\Support\PaymentChoice::hosted($method)) {
            return 'Awaiting '.$methodName.' checkout';
        }

        return $method ? 'No payment receipt recorded yet' : 'Payment details not recorded';
    };
@endphp
<div class="calendar-summary" aria-label="Reservation type colors">
    <div><span class="calendar-dot spot"></span><strong>Tourist spot</strong><small>{{ $bookings->count() }} reservations</small></div>
    <div><span class="calendar-dot hotel"></span><strong>Hotel</strong><small>{{ $hotelBookings->count() }} reservations</small></div>
    <div><span class="calendar-dot restaurant"></span><strong>Restaurant</strong><small>{{ $foodBookings->count() }} reservations</small></div>
</div>
<div class="calendar-status-key" aria-label="Reservation status styles">
    <span class="cal-chip approved">Approved by owner: {{ $bookings->where('status','approved')->count() + $hotelBookings->where('status','approved')->count() + $foodBookings->where('status','approved')->count() }}</span>
    <span class="cal-chip pending">Not approved yet: {{ $bookings->whereIn('status',$pendingStatuses)->count() + $hotelBookings->whereIn('status',$pendingStatuses)->count() + $foodBookings->whereIn('status',$pendingStatuses)->count() }}</span>
    <span class="cal-chip cancelled">Cancelled or rejected · {{ $bookings->whereIn('status',['cancelled','rejected'])->count() + $hotelBookings->whereIn('status',['cancelled','rejected'])->count() + $foodBookings->whereIn('status',['cancelled','rejected'])->count() }}</span>
</div>

<div class="calendar-navigation" id="calendarNavigation"><button type="button" data-calendar-nav="prev">Previous</button><strong id="calendarTitle"></strong><button type="button" data-calendar-nav="today">Today</button><button type="button" data-calendar-nav="next">Next</button></div>

<div class="calendar-scroll"><div id="calendar"></div></div>

</div>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>

<script>

document.addEventListener(
'DOMContentLoaded',
function()
{
    let calendarEl =
        document.getElementById(
            'calendar'
        );

    let calendar =
        new FullCalendar.Calendar(
            calendarEl,
            {

                initialView:
                    'dayGridMonth',

                height:'auto',
                dayMaxEvents: 2,
                eventMaxStack: 2,
                moreLinkText: 'more reservations',
                headerToolbar: false,
                buttonText: { today: 'Today', month: 'Month', week: 'Week', list: 'List' },

                events:
[

    {{-- ================= SPOT BOOKINGS ================= --}}

    @foreach($bookings as $booking)

    {

        title:
        @json(optional($booking->spot)->name ?? 'Tourist Spot'),

        start:
        '{{ $booking->booking_date }}',

        classNames:['cal-spot','cal-{{ $calendarStatus($booking->status) }}'],

        extendedProps:
        {
            type:'Spot',

            user:@json(optional($booking->user)->name ?? 'Guest'),

            place:@json(optional($booking->spot)->name ?? 'Tourist Spot'),

            quantity:'{{ $booking->quantity }}',

            total:'{{ number_format($booking->total_price,2) }}',

            status:@json($calendarReservationStatus($booking->status)),
            paymentStatus:@json($calendarPaymentStatus($booking))
        }

    },

    @endforeach



    {{-- ================= HOTEL BOOKINGS ================= --}}

    @foreach($hotelBookings as $booking)

    {

        title:
        @json(optional($booking->hotel)->name ?? 'Hotel'),

        start:
        '{{ $booking->check_in }}',

        end:
        '{{ $booking->check_out }}',

        classNames:['cal-hotel','cal-{{ $calendarStatus($booking->status) }}'],

        extendedProps:
        {
            type:'Hotel',

            user:@json(optional($booking->user)->name ?? 'Guest'),

            place:@json(optional($booking->hotel)->name ?? 'Hotel'),

            rooms:'{{ $booking->rooms }}',

            total:'{{ number_format($booking->total_price,2) }}',

            status:@json($calendarReservationStatus($booking->status)),
            paymentStatus:@json($calendarPaymentStatus($booking))
        }

    },

    @endforeach



    {{-- ================= RESTAURANT BOOKINGS ================= --}}

    @foreach($foodBookings as $booking)

    {

        title:
        @json(optional($booking->food)->name ?? 'Restaurant'),

        start:
        '{{ $booking->reservation_date }}',

        classNames:['cal-restaurant','cal-{{ $calendarStatus($booking->status) }}'],

        extendedProps:
        {
            type:'Restaurant',

            user:@json(optional($booking->user)->name ?? 'Guest'),

            place:@json(optional($booking->food)->name ?? 'Restaurant'),

            guests:'{{ $booking->guests }}',

            time:'{{ $booking->reservation_time }}',

            status:@json($calendarReservationStatus($booking->status)),
            paymentStatus:@json($calendarPaymentStatus($booking))
        }

    },

    @endforeach

],

                eventClick:function(info)
{
    let details =

        'Type: ' + info.event.extendedProps.type +

        '\nName: ' + info.event.extendedProps.place +

        '\nUser: ' + info.event.extendedProps.user +

        '\nReservation status: ' + info.event.extendedProps.status +

        '\nPayment status: ' + info.event.extendedProps.paymentStatus;

    if(info.event.extendedProps.type == 'Spot')
    {
        details +=

        '\nQuantity: ' +
        info.event.extendedProps.quantity +

        '\nTotal: PHP ' +
        info.event.extendedProps.total;
    }

    if(info.event.extendedProps.type == 'Hotel')
    {
        details +=

        '\nRooms: ' +
        info.event.extendedProps.rooms +

        '\nTotal: PHP ' +
        info.event.extendedProps.total;
    }

    if(info.event.extendedProps.type == 'Restaurant')
    {
        details +=

        '\nGuests: ' +
        info.event.extendedProps.guests +

        '\nTime: ' +
        info.event.extendedProps.time;
    }

    alert(details);
}

            }
        );

    calendar.render();

    const calendarHeading = document.getElementById('calendarNavigation');
    const updateCalendarTitle = () => document.getElementById('calendarTitle').textContent = calendar.view.title;
    updateCalendarTitle();
    calendar.on('datesSet', updateCalendarTitle);
    calendarHeading.addEventListener('click', (event) => {
        const action = event.target.dataset.calendarNav;
        if (!action) return;
        calendar[action]();
    });

    document.getElementById('calendarPeriod').addEventListener('change', function () {
        if (this.value === 'today') { calendar.today(); calendar.changeView('timeGridDay'); }
        if (this.value === 'week') { calendar.changeView('timeGridWeek'); }
        if (this.value === 'month') { calendar.changeView('dayGridMonth'); }
        if (this.value === 'list') { calendar.changeView('listWeek'); }
    });
});

</script>

</body>
</html>
