using System;
using System.Collections.Generic;
using System.Text;
using System.Globalization;
using System.IO;

sealed class JsonReader {
    readonly string data;int p;
    JsonReader(string s){data=s;}
    public static object Parse(string s){var r=new JsonReader(s);var value=r.Value(0);r.Space();if(r.p!=s.Length)throw new IOException("JSON no válido.");return value;}
    void Space(){while(p<data.Length&&char.IsWhiteSpace(data[p]))p++;}
    bool Take(char c){Space();if(p<data.Length&&data[p]==c){p++;return true;}return false;}
    void Need(char c){if(!Take(c))throw new IOException("JSON no válido.");}
    string StringValue(){
        Need('"');var b=new StringBuilder();
        while(p<data.Length){char c=data[p++];if(c=='"')return b.ToString();
            if(c=='\\'){if(p>=data.Length)break;char e=data[p++];switch(e){
                case '"':case '\\':case '/':b.Append(e);break;case 'b':b.Append('\b');break;case 'f':b.Append('\f');break;case 'n':b.Append('\n');break;case 'r':b.Append('\r');break;case 't':b.Append('\t');break;
                case 'u':if(p+4>data.Length)throw new IOException("JSON no válido.");b.Append((char)int.Parse(data.Substring(p,4),NumberStyles.HexNumber,CultureInfo.InvariantCulture));p+=4;break;
                default:throw new IOException("JSON no válido.");
            }}else{if(c<32)throw new IOException("JSON no válido.");b.Append(c);}
        }throw new IOException("JSON no válido.");
    }
    object Value(int depth){
        if(depth>64)throw new IOException("JSON demasiado complejo.");Space();if(p>=data.Length)throw new IOException("JSON incompleto.");
        char c=data[p];if(c=='"')return StringValue();
        if(Take('{')){var d=new Dictionary<string,object>();if(Take('}'))return d;do{string key=StringValue();Need(':');d.Add(key,Value(depth+1));}while(Take(','));Need('}');return d;}
        if(Take('[')){var l=new List<object>();if(Take(']'))return l.ToArray();do{l.Add(Value(depth+1));}while(Take(','));Need(']');return l.ToArray();}
        foreach(string value in new[]{"true","false","null"}){if(p+value.Length<=data.Length&&data.Substring(p,value.Length)==value){p+=value.Length;return value=="null"?null:(object)(value=="true");}}
        int start=p;while(p<data.Length&&"0123456789-+.eE".IndexOf(data[p])>=0)p++;
        double number;if(start==p||!Double.TryParse(data.Substring(start,p-start),NumberStyles.Float,CultureInfo.InvariantCulture,out number))throw new IOException("JSON no válido.");return number;
    }
}
