@extends('errors.layout')
@section('code', '403')
@section('title', "You can't open this page")
@section('message')
{{ $exception->getMessage() ?: "Your role doesn't include this page. Ask your principal if you need it." }}
@endsection
