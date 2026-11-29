const socket = new WebSocket('ws://localhost:8080');
//const socket = new WebSocket(" https://fe87-39-46-10-36.ngrok-free.app")

const tripId = window.tripId;
const holdToken = window.holdToken;
const MAX_SEATS = 4;

// Seats still held by this visitor when the page loaded (after a reload, or
// after closing and reopening the browser before the hold ran out).
let selectedSeats = (window.mySeats || []).map(normalizeSeat);
let socketSeats = [];

// Seats we just asked the server to hold, and when we asked. A broadcast that
// was built before our hold landed must not drop them from "Your seats".
const pendingHolds = new Map();
const PENDING_GRACE_MS = 3000;

const chipContainer  = document.querySelector('.chip-container');
const totalContainer = document.querySelector('.total-container');
const totalPrice     = document.querySelector('.total-price');
const paymentButton  = document.querySelector('.payment-button');
const selectedCount  = document.querySelector('.selected-count');
const limitMsg       = document.querySelector('.seat-limit-msg');

function normalizeSeat(seat) {
    return {
        ...seat,
        trip_seat_id: Number(seat.trip_seat_id),
        trip_id: Number(seat.trip_id),
        fare: Number(seat.fare),
    };
}

const isMine = (seatId) => selectedSeats.some((s) => s.trip_seat_id === Number(seatId));

paymentButton.addEventListener('click', (event) => {
    const seatIds = selectedSeats.map((item) => item.trip_seat_id);

    if (!seatIds.length) {
        event.preventDefault();
        alert('Please select at least one seat.');
        return;
    }

    const box = document.getElementById('seat-inputs');
    box.innerHTML = '';
    for (const id of seatIds) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'seat_ids[]';
        input.value = id;
        box.append(input);
    }
});

chipContainer.addEventListener('click', (e) => {
    const btn = e.target.closest('.remove-seat');
    if (!btn) return;
    releaseSeat(Number(btn.dataset.removeSeatId));
});

function sendSeatChange(seat, status) {
    socket.send(JSON.stringify({
        action: 'seat_status_change',
        trip_id: seat.trip_id,
        seat_id: seat.trip_seat_id,
        status,
        hold_token: holdToken,
    }));
}

function holdSeat(seat) {
    if (isMine(seat.trip_seat_id)) return;

    if (selectedSeats.length >= MAX_SEATS) {
        limitMsg?.classList.remove('hidden');
        return;
    }

    const selected = normalizeSeat({ ...seat, status: 'hold' });
    selectedSeats.push(selected);
    pendingHolds.set(selected.trip_seat_id, Date.now());

    const live = socketSeats.find((s) => Number(s.trip_seat_id) === selected.trip_seat_id);
    if (live) live.status = 'hold';

    sendSeatChange(selected, 'hold');
    render();
}

function releaseSeat(seatId) {
    const seat = selectedSeats.find((s) => s.trip_seat_id === seatId);
    if (!seat) return;

    selectedSeats = selectedSeats.filter((s) => s.trip_seat_id !== seatId);
    pendingHolds.delete(seatId);

    const live = socketSeats.find((s) => Number(s.trip_seat_id) === seatId);
    if (live) live.status = 'available';

    sendSeatChange(seat, 'available');
    render();
}

/**
 * After a server update, drop seats from "Your seats" that are no longer held
 * (hold expired and was released, or the seat got booked).
 */
function reconcileSelected() {
    const now = Date.now();

    selectedSeats = selectedSeats.filter((mine) => {
        const pendingSince = pendingHolds.get(mine.trip_seat_id);
        if (pendingSince && now - pendingSince < PENDING_GRACE_MS) return true;
        pendingHolds.delete(mine.trip_seat_id);

        const live = socketSeats.find((s) => Number(s.trip_seat_id) === mine.trip_seat_id);
        return live && live.status === 'hold';
    });
}

function renderSelectedSeats() {
    chipContainer.innerHTML = selectedSeats.map((item) =>
        `<span class="inline-flex items-center gap-2 rounded-full bg-navy-50 py-1.5 pl-3 pr-1.5 text-sm font-bold text-navy-700">
            Seat ${item.seat_number}
            <button type="button" data-remove-seat-id="${item.trip_seat_id}" class="remove-seat grid h-6 w-6 place-items-center rounded-full hover:bg-white" aria-label="Remove seat ${item.seat_number}">
                <svg viewBox="0 0 20 20" class="h-3.5 w-3.5" fill="currentColor">
                    <path d="m5.3 4.2 4.7 4.7 4.7-4.7 1.1 1.1-4.7 4.7 4.7 4.7-1.1 1.1-4.7-4.7-4.7 4.7-1.1-1.1 4.7-4.7-4.7-4.7z" />
                </svg>
            </button>
        </span>`
    ).join('');

    totalContainer.classList.toggle('hidden', selectedSeats.length === 0);

    const price = selectedSeats.reduce((sum, seat) => sum + Number(seat.fare), 0);
    totalPrice.innerHTML = `${price.toLocaleString('en-US')} PKR`;

    if (selectedCount) selectedCount.textContent = selectedSeats.length;
    if (selectedSeats.length < MAX_SEATS) limitMsg?.classList.add('hidden');

    paymentButton.disabled = selectedSeats.length === 0;
}

// Keep in sync with seatClass() in helpers.php
const seatClass = (status, mine) => {
    const base = 'seat relative w-[46px] min-w-[46px] h-[46px] min-h-[46px] not-mobile:w-[38px] not-mobile:min-w-[38px] not-mobile:h-[38px] not-mobile:min-h-[38px] flex items-center justify-center rounded-xl text-sm sm:text-base font-bold focus:outline-none focus-visible:ring-4';

    if (mine) return `${base} border-2 border-blue-600 bg-blue-600 text-white shadow-md hover:bg-blue-700 focus-visible:ring-blue-100`;
    if (status === 'booked') return `${base} border-2 border-gray-200 bg-gray-200 text-gray-400 cursor-not-allowed`;
    if (status === 'hold') return `${base} border-2 border-yellow-300 bg-yellow-100 text-yellow-700 cursor-not-allowed`;
    return `${base} border-2 border-slate-200 bg-white text-slate-700 hover:border-navy-600 hover:shadow-md focus-visible:ring-navy-100`;
};

const check = '<svg viewBox="0 0 20 20" class="h-3.5 w-3.5" fill="currentColor"><path d="M7.6 13.2 4.4 10l-1.1 1.1 4.3 4.3 9-9-1.1-1.1z"/></svg>';

function renderSeats() {
    // Until the socket sends the live map, keep the server-rendered seats
    if (!socketSeats.length) return;

    const group = document.querySelector('.seat-grid');
    group.replaceChildren();

    socketSeats.forEach((seat) => {
        const mine = isMine(seat.trip_seat_id);
        const btn = document.createElement('button');

        btn.type = 'button';
        btn.className = seatClass(seat.status, mine);
        btn.dataset.seatId = seat.trip_seat_id;

        if (mine) {
            btn.innerHTML = check;
            btn.title = `Seat ${seat.seat_number} — yours. Click to release.`;
            btn.setAttribute('aria-label', `Seat ${seat.seat_number}, your seat. Click to release.`);
            btn.onclick = () => releaseSeat(Number(seat.trip_seat_id));
        } else if (seat.status === 'available') {
            btn.textContent = seat.seat_number;
            btn.setAttribute('aria-label', `Seat ${seat.seat_number}, available`);
            btn.onclick = () => holdSeat(seat);
        } else {
            btn.textContent = seat.seat_number;
            btn.disabled = true;
            btn.setAttribute('aria-label', `Seat ${seat.seat_number}, ${seat.status === 'hold' ? 'on hold' : 'booked'}`);
        }

        group.appendChild(btn);
    });
}

function render() {
    renderSeats();
    renderSelectedSeats();
}

socket.onopen = function () {
    socket.send(JSON.stringify({ action: 'join_trip', trip_id: tripId }));
};

socket.onmessage = function (event) {
    const msg = JSON.parse(event.data);

    if (msg.type === 'join_trip' || msg.type === 'seat_status_change') {
        const data = msg.data;

        if (Array.isArray(data) && data.length > 0) {
            socketSeats = data;
            reconcileSelected();

            const available = socketSeats.filter((s) => s.status === 'available').length;
            document.querySelector('.total-seats').textContent = socketSeats.length;
            document.querySelector('.available-seats').textContent = available;
        }
    }

    render();
};

socket.onclose = function () {
    console.log('Disconnected');
};

// Restored seats show up straight away, before the socket connects
renderSelectedSeats();
