<!DOCTYPE html>
<html lang="en">

<head>
    <!-- Title -->
    <title>Digital Henkaten</title>
    <!-- Required Meta Tag -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="handheldfriendly" content="true" />
    <meta name="MobileOptimized" content="width" />
    <meta name="description" content="Mordenize" />
    <meta name="author" content="" />
    <meta name="keywords" content="Mordenize" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <!-- Favicon -->
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/favicon.ico') }}" />
    <!-- Owl Carousel -->
    {{-- <link rel="stylesheet" href={{ asset('dist/libs/datatables.net-bs5/css/dataTables.bootstrap5.min.css') }}> --}}
    <link href="{{ asset('css/dataTables.bootstrap4.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/bootstrap4-toggle.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/owl.carousel.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/owl.theme.default.min.css') }}">
    <link rel="stylesheet" href={{ asset('dist/libs/select2/dist/css/select2.min.css') }}>
    <link href="{{ asset('css/iziToast.min.css') }}" rel="stylesheet">
    <!-- Core Css -->
    <link id="themeColors" rel="stylesheet" href={{ asset('dist/css/style.min.css') }} />
    <link rel="stylesheet" href={{ asset('dist/css/daterangepicker.css') }} />
    <script src="{{ asset('js/highcharts.js') }}"></script>
    <style>
        .vertical-carousel {
            overflow: hidden;
            height: 795px;
            /* Sesuaikan tinggi carousel dengan kebutuhan Anda */
            position: relative;
        }

        .carousel-inner {
            display: flex;
            flex-direction: column;
            transition: transform 0.5s ease-in-out;
            height: 100%;
            width: 100%;
            /* Menyesuaikan tinggi carousel inner dengan tinggi carousel */
        }

        .carousel-item {
            width: 100% !important;
            /* max-width: 100% !important; */
            left: 0;
            flex: 1;
            /* Mengisi tinggi yang tersedia dalam carousel */
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }
    </style>
</head>

<body>
    <!-- Preloader -->
    <div class="preloader">
        <img src="{{ asset('images/favicon.ico') }}" alt="loader" class="lds-ripple img-fluid" />
    </div>
    <!-- Body Wrapper -->
    <div class="page-wrapper" id="main-wrapper" data-layout="horizontal" data-navbarbg="skin6" data-sidebartype="full"
        data-sidebar-position="fixed" data-header-position="fixed">
        <!-- Header Start -->
        @include('layouts.partials.header')

        <!-- Header End -->
        <!-- Sidebar Start -->
        @include('layouts.partials.nav')

        <!-- Sidebar End -->
        <!-- Main wrapper -->
        <div class="body-wrapper">
            <div class="container-fluid mw-100 px-5">

                {{-- main content here --}}
                @yield('main')
                {{-- maion content --}}

            </div>
        </div>
        <div class="dark-transparent sidebartoggler"></div>
    </div>
    <!--  Search Bar -->
    <div class="modal fade" id="exampleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div class="modal-content rounded-1">
                <div class="modal-header border-bottom">
                    <input type="search" class="form-control fs-3" placeholder="Search here" id="search" />
                    <span data-bs-dismiss="modal" class="lh-1 cursor-pointer">
                        <i class="ti ti-x fs-5 ms-3"></i>
                    </span>
                </div>
                <div class="modal-body message-body" data-simplebar="">
                    <h5 class="mb-0 fs-5 p-1">Quick Page Links</h5>
                    <ul class="list mb-0 py-2">
                        <li class="p-1 mb-1 bg-hover-light-black">
                            <a href="/dashboard">
                                <span class="fs-3 text-black fw-normal d-block">Main Dashboard</span>
                                <span class="fs-3 text-muted d-block">/dashboard</span>
                            </a>
                        </li>
                        <li class="p-1 mb-1 bg-hover-light-black">
                            <a href="/lineDashboard">
                                <span class="fs-3 text-black fw-normal d-block">Line Dashboard</span>
                                <span class="fs-3 text-muted d-block">/lineDashboard</span>
                            </a>
                        </li>
                        <li class="p-1 mb-1 bg-hover-light-black">
                            <a href="/employee/planning">
                                <span class="fs-3 text-black fw-normal d-block">Planning</span>
                                <span class="fs-3 text-muted d-block">/employee/planning</span>
                            </a>
                        </li>
                        <li class="p-1 mb-1 bg-hover-light-black">
                            <a href="/history">
                                <span class="fs-3 text-black fw-normal d-block">Henkaten History</span>
                                <span class="fs-3 text-muted d-block">/history</span>
                            </a>
                        </li>
                        <li class="p-1 mb-1 bg-hover-light-black">
                            <a href="/employee">
                                <span class="fs-3 text-black fw-normal d-block">Employee</span>
                                <span class="fs-3 text-muted d-block">/employee</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- Import Js Files -->
    {{-- <script src={{ asset('dist/js/datatable/datatable-basic.init.js') }}></script>
    <script src={{ asset('dist/libs/datatables.net/js/jquery.dataTables.min.js') }}></script> --}}
    <script src={{ asset('dist/libs/jquery/dist/jquery.min.js') }}></script>
    <script src={{ asset('dist/libs/jquery-ui/dist/jquery-ui.min.js') }}></script>
    <script src={{ asset('dist/libs/simplebar/dist/simplebar.min.js') }}></script>
    <script src={{ asset('dist/libs/jquery-repeater/jquery.repeater.min.js') }}></script>
    <script src={{ asset('dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}></script>
    <!--  core files -->
    <script src={{ asset('dist/js/app.min.js') }}></script>
    <script src={{ asset('dist/js/app.horizontal.init.js') }}></script>
    <script src={{ asset('dist/js/sidebarmenu.js') }}></script>
    <script src={{ asset('dist/js/repeater-init.js') }}></script>
    <script src={{ asset('dist/js/custom.js') }}></script>
    <script src={{ asset('js/jquery.dataTables.min.js') }}></script>
    <script src={{ asset('js/dataTables.bootstrap4.min.js') }}></script>
    <script src={{ asset('js/owl.carousel.min.js') }}></script>
    <!--  current page js files -->
    <script src={{ asset('dist/js/dashboard.js') }}></script>
    <script src={{ asset('dist/js/plugins/toastr-init.js') }}></script>
    <script src={{ asset('dist/libs/select2/dist/js/select2.full.min.js') }}></script>
    <script src={{ asset('dist/js/forms/select2.init.js') }}></script>
    <script src={{ asset('js/bootstrap4-toggle.min.js') }}></script>
    <script src={{ asset('dist/js/moment.js') }}></script>
    <script src={{ asset('dist/js/daterangepicker.js') }}></script>
    <script>
        /*******************************************/
        // Basic Date Range Picker
        /*******************************************/
        $(".daterange").daterangepicker();

        /*******************************************/
        // Date & Time
        /*******************************************/
        $(".datetime").daterangepicker({
            timePicker: true,
            timePickerIncrement: 30,
            locale: {
                format: "MM/DD/YYYY h:mm A",
            },
        });

        /*******************************************/
        //Calendars are not linked
        /*******************************************/
        $(".timeseconds").daterangepicker({
            timePicker: true,
            timePickerIncrement: 30,
            timePicker24Hour: true,
            timePickerSeconds: true,
            locale: {
                format: "MM-DD-YYYY h:mm:ss",
            },
        });

        /*******************************************/
        // Single Date Range Picker
        /*******************************************/
        $(".singledate").daterangepicker({
            singleDatePicker: true,
            showDropdowns: true,
        });

        /*******************************************/
        // Auto Apply Date Range
        /*******************************************/
        $(".autoapply").daterangepicker({
            autoApply: true,
        });

        /*******************************************/
        // Calendars are not linked
        /*******************************************/
        $(".linkedCalendars").daterangepicker({
            linkedCalendars: false,
        });

        /*******************************************/
        // Date Limit
        /*******************************************/
        $(".dateLimit").daterangepicker({
            dateLimit: {
                days: 7,
            },
        });

        /*******************************************/
        // Show Dropdowns
        /*******************************************/
        $(".showdropdowns").daterangepicker({
            showDropdowns: true,
        });

        /*******************************************/
        // Show Week Numbers
        /*******************************************/
        $(".showweeknumbers").daterangepicker({
            showWeekNumbers: true,
        });

        /*******************************************/
        // Top of the form-control open alignment
        /*******************************************/
        $(".drops").daterangepicker({
            drops: "up", // up/down
        });

        var today = moment().startOf('day'); // Start of today (00:00:00)

        /*******************************************/
        // Custom button options
        /*******************************************/
        $(".buttonClass").daterangepicker({
            drops: "up",
            buttonClasses: "btn",
            applyClass: "btn-info",
            cancelClass: "btn-danger",
            minDate: today // Disable days before today

        });

        $('#planned-input').on('apply.daterangepicker', function(ev, picker) {
            $('#unplanned-input').prop('disabled', true);
        });

        // On cancel event for planned date picker (in case user cancels the selection)
        $('#planned-input').on('cancel.daterangepicker', function(ev, picker) {
            $(this).val(''); // Reset value
            $('#unplanned-input').prop('disabled', false);
        });

        // On apply event for unplanned date picker
        $('#unplanned-input').on('apply.daterangepicker', function(ev, picker) {
            $('#planned-input').prop('disabled', true);
        });

        // On cancel event for unplanned date picker (in case user cancels the selection)
        $('#unplanned-input').on('cancel.daterangepicker', function(ev, picker) {
            $(this).val(''); // Reset value
            $('#planned-input').prop('disabled', false);
        });
    </script>
    <script>
        function refreshPage() {
            location.reload(true); // Reload the page with a hard refresh
        }

        // Function to calculate the time until the next refresh
        function timeUntilNextRefresh(hours, minutes, seconds) {
            var now = new Date();
            var targetTime = new Date();

            // Set the target time
            targetTime.setHours(hours, minutes, seconds, 0);

            // Calculate the time difference
            var timeDiff = targetTime - now;

            // If the target time has already passed for today, set it for tomorrow
            if (timeDiff <= 0) {
                targetTime.setDate(targetTime.getDate() + 1);
                timeDiff = targetTime - now;
            }

            // Return the time difference in milliseconds
            return timeDiff;
        }

        // Function to schedule the refresh based on the specified times
        function scheduleRefresh() {
            var now = new Date();
            var nextRefreshTime;

            // Define the refresh times (24-hour format)
            var refreshTimes = [{
                    hours: 14,
                    minutes: 10,
                    seconds: 0
                },
                {
                    hours: 22,
                    minutes: 10,
                    seconds: 0
                },
                {
                    hours: 6,
                    minutes: 0,
                    seconds: 0
                }
            ];

            // Find the next refresh time
            for (var i = 0; i < refreshTimes.length; i++) {
                var timeDiff = timeUntilNextRefresh(refreshTimes[i].hours, refreshTimes[i].minutes, refreshTimes[i]
                    .seconds);

                if (nextRefreshTime === undefined || timeDiff < nextRefreshTime) {
                    nextRefreshTime = timeDiff;
                }
            }

            // Schedule the refresh
            setTimeout(refreshPage, nextRefreshTime);
        }

        // Initial schedule
        scheduleRefresh();

        $(document).ready(function() {
            var storedOriginId = localStorage.getItem('origin_id');

            // If origin_id exists, update the navbar links dynamically
            if (storedOriginId) {
                $('#dashboard-link').attr('href', '/dashboard/' + storedOriginId);
                $('#lineDashboard-link').attr('href', '/lineDashboard/' + storedOriginId);
                $('#employee-link').attr('href', '/employee/' + storedOriginId);
                $('#attendance-link').attr('href', '/attendance/' + storedOriginId);
                $('.history-link').attr('href', '/history/' + storedOriginId);
                $('#planning-link').attr('href', '/employee/planning/' + storedOriginId);
                $('.planning-link').attr('href', '/employee/planning/' + storedOriginId);
                $('#skill-link').attr('href', '/skill/' + storedOriginId);
                $('#skillMinimum-link').attr('href', '/skill/minimum/' + storedOriginId);
                $('#addLine-link').attr('href', '/lines/' + storedOriginId);
                $('#henkatenManagement-link').attr('href', '/henkatenManagement/' + storedOriginId);
                $('#safety-theme-link').attr('href', '/safetyThemeHistory/' + storedOriginId);
            }
        })

        $('#logout').on('click', function() {
            localStorage.removeItem('origin_id');
            document.cookie = "origin=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;";
        });
    </script>
</body>

</html>
