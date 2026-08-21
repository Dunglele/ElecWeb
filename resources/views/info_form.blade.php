<form action="{{ route('info.process') }}" method="POST">
    @csrf
    Ho ten: <input type="text" name="hoten"><br>
    Email: <input type ="email" name="email"><br>
    Phone: <input type="text" name="phone"><br>
    <input type="submit" value="Gui">
</form>
