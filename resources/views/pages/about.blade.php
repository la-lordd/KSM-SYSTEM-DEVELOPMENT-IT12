@extends('layouts.app')

@section('content')
<section class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <h1 class="mb-4">About KSM Sand &amp; Gravel</h1>
            <p>
                KSM Sand &amp; Gravel is a hardware and construction supply store located at
                Del Pillar Extension, Davao City. Established in 2010, the store serves
                homeowners, contractors, builders, and construction firms.
            </p>
            <p>
                The store supplies sand, gravel, cement, hollow blocks, steel bars, lumber,
                plumbing and electrical supplies, paints, and hand and power tools for
                retail and wholesale customers.
            </p>
            <h2 class="h4 mt-4">Our mission</h2>
            <p>
                To supply reliable construction and hardware materials, delivered on time
                and at fair prices, so that every homeowner and contractor can complete
                their projects successfully.
            </p>
            <a href="{{ route('contact') }}" class="btn btn-primary">Contact the store</a>
        </div>
    </div>
</section>
@endsection
